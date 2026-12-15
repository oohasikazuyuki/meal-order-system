<?php
namespace App\Service;

use App\Repository\UserRepository;
use Cake\I18n\DateTime;
use Cake\ORM\TableRegistry;

class AuthService
{
    /** ログインの有効日数。過ぎたらログインし直してもらう */
    private const TOKEN_TTL_DAYS = 30;

    private UserRepository $userRepository;

    public function __construct()
    {
        $this->userRepository = new UserRepository();
    }

    /**
     * ログイン処理
     */
    public function login(string $loginId, string $password): array
    {
        if (!$loginId || !$password) {
            return [
                'success' => false,
                'status' => 400,
                'message' => 'ログインIDとパスワードは必須です'
            ];
        }

        $user = $this->userRepository->findByLoginId($loginId);

        if (!$user || !password_verify($password, $user->password)) {
            return [
                'success' => false,
                'status' => 401,
                'message' => 'ログインIDまたはパスワードが正しくありません'
            ];
        }

        // トークン生成・保存
        $token = bin2hex(random_bytes(32));
        $user->api_token = $token;
        $user->api_token_expires_at = DateTime::now()->addDays(self::TOKEN_TTL_DAYS);
        $this->userRepository->save($user);

        return [
            'success' => true,
            'token' => $token,
            'user' => $this->toArray($user)
        ];
    }

    /**
     * 食数管理システム（kamaho）のアカウントでログインする。
     *
     * 初めての人は利用者を作る（kamaho 側で職員・管理者だけに絞っている）。権限と所属ブロックは作るときだけ kamaho に合わせ、
     * 以降はこちらで変えた値を残す。受け取ったトークンは食数の取得にも使うので、暗号化して持つ。
     *
     * @param array{kamaho_user_id: int, name: string, is_admin: bool, rooms: list<string>} $profile
     */
    public function loginWithKamaho(string $kamahoToken, array $profile): array
    {
        $user = $this->userRepository->findByKamahoUserId($profile['kamaho_user_id']);
        if (!$user) {
            $user = $this->userRepository->create([
                'name'     => $profile['name'] !== '' ? $profile['name'] : '食数管理システムの利用者',
                'login_id' => 'kamaho-' . $profile['kamaho_user_id'],
                // 既存スキーマ互換（email は必須の列。UserService と同じ形）
                'email'    => sprintf('kamaho-%d@local.invalid', $profile['kamaho_user_id']),
                // ID・パスワードではログインさせない（誰も知らないランダムな値）
                'password' => password_hash(bin2hex(random_bytes(32)), PASSWORD_DEFAULT),
                'role'     => $profile['is_admin'] ? 'admin' : 'user',
                'block_id' => $this->blockIdForRooms($profile['rooms']),
            ], ['accessibleFields' => ['email' => true]]);
            $user->kamaho_user_id = $profile['kamaho_user_id'];
        }

        $token = bin2hex(random_bytes(32));
        $user->api_token = $token;
        $user->api_token_expires_at = DateTime::now()->addDays(self::TOKEN_TTL_DAYS);
        $user->kamaho_token_enc = (new CredentialCryptoService())->encrypt($kamahoToken);
        $user->kamaho_linked_at = DateTime::now();
        if (!$this->userRepository->save($user)) {
            return ['success' => false, 'status' => 500, 'message' => 'ログインできませんでした。'];
        }

        return ['success' => true, 'token' => $token, 'user' => $this->toArray($user)];
    }

    /** 所属部屋が入っているブロックが1つに決まるなら、そのブロック */
    private function blockIdForRooms(array $roomNames): ?int
    {
        if ($roomNames === []) {
            return null;
        }
        $ids = TableRegistry::getTableLocator()->get('Blocks')->find()
            ->contain(['Room1', 'Room2'])
            ->all()
            ->filter(fn($b) => in_array($b->room1?->name, $roomNames, true) || in_array($b->room2?->name, $roomNames, true))
            ->extract('id')
            ->toList();

        return count($ids) === 1 ? (int)$ids[0] : null;
    }

    /**
     * Userオブジェクトを配列に変換（文字化け対策）
     */
    private function toArray($user): array
    {
        return [
            'id' => (int)$user->id,
            'name' => (string)$user->name,
            'login_id' => (string)$user->login_id,
            'role' => (string)$user->role,
            'block_id' => $user->block_id !== null ? (int)$user->block_id : null,
            'kamaho_login_id' => $user->kamaho_login_id ? (string)$user->kamaho_login_id : null,
            'has_kamaho_link' => !empty($user->kamaho_token_enc),
        ];
    }

    /**
     * ログアウト処理
     */
    public function logout(?string $token): bool
    {
        if (!$token) {
            return false;
        }

        $user = $this->userRepository->findByApiToken($token);
        if ($user) {
            $user->api_token = null;
            $user->api_token_expires_at = null;
            return $this->userRepository->save($user);
        }

        return false;
    }

    /**
     * 認証ユーザー情報取得
     */
    public function getAuthenticatedUser(?string $token): array
    {
        if (!$token) {
            return [
                'success' => false,
                'status' => 401,
                'message' => '未認証'
            ];
        }

        $user = $this->userRepository->findByApiToken($token);

        // 期限が空のトークンは期限導入前のもの。無効として扱う
        if (!$user || $user->api_token_expires_at === null || $user->api_token_expires_at->isPast()) {
            return [
                'success' => false,
                'status' => 401,
                'message' => 'トークンが無効です'
            ];
        }

        return [
            'success' => true,
            'user' => $this->toArray($user)
        ];
    }

    /**
     * Bearerトークンを抽出
     */
    public function extractBearerToken(string $authHeader): ?string
    {
        if (preg_match('/^Bearer\s+(.+)$/i', $authHeader, $m)) {
            return $m[1];
        }
        return null;
    }
}

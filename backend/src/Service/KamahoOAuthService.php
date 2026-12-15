<?php
namespace App\Service;

use Cake\Cache\Cache;
use Cake\Log\Log;

/**
 * 食数管理システム（kamaho）との連携（OAuth 2.0 認可コード + PKCE）と、連携で受け取ったトークンでの食数取得。
 *
 * 発注システムは kamaho のパスワードを受け取らない。ボタンから kamaho の許可画面へ移り、
 * 許可されると戻り先（KAMAHO_OAUTH_REDIRECT_URI）に認可コードが付いて戻る。それをサーバー間でトークンに換える。
 *
 * 設定: KAMAHO_BASE_URL / KAMAHO_OAUTH_CLIENT_ID / KAMAHO_OAUTH_CLIENT_SECRET / KAMAHO_OAUTH_REDIRECT_URI
 */
class KamahoOAuthService
{
    private const STATE_CACHE = 'kamaho_oauth';

    private string $baseUrl;
    private string $clientId;
    private string $clientSecret;
    private string $redirectUri;

    public function __construct()
    {
        $this->baseUrl      = rtrim((string)(getenv('KAMAHO_BASE_URL') ?: 'https://kamaho-shokusu.jp'), '/');
        $this->clientId     = (string)(getenv('KAMAHO_OAUTH_CLIENT_ID') ?: 'meal-order');
        $this->clientSecret = (string)(getenv('KAMAHO_OAUTH_CLIENT_SECRET') ?: '');
        $this->redirectUri  = (string)(getenv('KAMAHO_OAUTH_REDIRECT_URI') ?: '');
    }

    public function isConfigured(): bool
    {
        return $this->clientSecret !== '' && $this->redirectUri !== '';
    }

    /**
     * 許可画面の URL と state。state（なりすまし防止）と PKCE の verifier は、戻ってくるまでサーバー側に置いておく。
     * 画面は state をブラウザにも控え、戻ってきたときに同じか確かめる（他人が始めた手続きでログインさせられないように）。
     *
     * @param int|null $userId 連携ならその利用者。ログイン（まだ誰か分からない）なら null
     * @return array{url: string, state: string}
     */
    public function authorizeUrl(?int $userId): array
    {
        $state    = bin2hex(random_bytes(16));
        $verifier = self::base64url(random_bytes(48)); // 64文字
        Cache::write('state_' . $state, ['user_id' => $userId, 'verifier' => $verifier], self::STATE_CACHE);

        $url = $this->baseUrl . '/oauth/authorize?' . http_build_query([
            'response_type'         => 'code',
            'client_id'             => $this->clientId,
            'redirect_uri'          => $this->redirectUri,
            'state'                 => $state,
            'code_challenge'        => self::base64url(hash('sha256', $verifier, true)),
            'code_challenge_method' => 'S256',
        ]);

        return ['url' => $url, 'state' => $state];
    }

    /**
     * 戻ってきた認可コードをトークンに換える。state は1回だけ使える。
     *
     * @param int|null $userId 始めたときと同じ（ログインなら null）
     * @throws \RuntimeException state が合わない・kamaho が拒否した
     */
    public function exchange(?int $userId, string $code, string $state): string
    {
        $key   = 'state_' . $state;
        $saved = $state === '' ? null : Cache::read($key, self::STATE_CACHE);
        Cache::delete($key, self::STATE_CACHE);
        if (!is_array($saved) || !array_key_exists('user_id', $saved) || $saved['user_id'] !== $userId) {
            throw new \RuntimeException('連携の手続きの期限が切れたか、別の画面で始めたものです。もう一度ボタンから連携してください。');
        }

        [$status, $body] = $this->request('POST', '/oauth/token', [
            'grant_type'    => 'authorization_code',
            'client_id'     => $this->clientId,
            'client_secret' => $this->clientSecret,
            'code'          => $code,
            'redirect_uri'  => $this->redirectUri,
            'code_verifier' => $saved['verifier'],
        ]);
        $token = (string)($body['access_token'] ?? '');
        if ($status !== 200 || $token === '') {
            Log::warning('KamahoOAuthService: token exchange failed: HTTP ' . $status . ' ' . ($body['error'] ?? ''));
            throw new \RuntimeException('食数管理システムとの連携に失敗しました。もう一度お試しください。');
        }

        return $token;
    }

    /**
     * トークンの持ち主。
     *
     * @return array{kamaho_user_id: int, name: string, is_admin: bool, rooms: list<string>}
     * @throws \RuntimeException 取得できなかった
     */
    public function fetchProfile(string $token): array
    {
        [$status, $body] = $this->request('GET', '/oauth/userinfo', null, $token);
        $id = (int)($body['sub'] ?? 0);
        if ($status !== 200 || $id <= 0) {
            throw new \RuntimeException('食数管理システムからアカウントの情報を取得できませんでした。');
        }

        return [
            'kamaho_user_id' => $id,
            'name'           => (string)($body['name'] ?? ''),
            'is_admin'       => !empty($body['is_admin']),
            'rooms'          => array_values(array_map('strval', (array)($body['rooms'] ?? []))),
        ];
    }

    /** 連携の解除。kamaho 側で取り消せなくても、こちらでは消す（呼び出し側） */
    public function revoke(string $token): void
    {
        try {
            $this->request('POST', '/oauth/revoke', [
                'client_id'     => $this->clientId,
                'client_secret' => $this->clientSecret,
                'token'         => $token,
            ]);
        } catch (\RuntimeException $e) {
            Log::warning('KamahoOAuthService: revoke failed: ' . $e->getMessage());
        }
    }

    /**
     * 期間の部屋名別・食事種別別食数。
     *
     * @return array<string, array<string, array<int, int>>> 日付 => 部屋名 => [meal_type => count]
     * @throws KamahoLinkInvalidException トークンが無効（取り消された・権限が外れた）
     * @throws \RuntimeException 取得できなかった
     */
    public function getMealCountsByRoomForRange(string $token, string $from, string $to): array
    {
        [$status, $body] = $this->request('GET', '/api/meal-counts?' . http_build_query(['from' => $from, 'to' => $to]), null, $token);
        if ($status === 401) {
            throw new KamahoLinkInvalidException('食数管理システムとの連携が無効になっています。連携し直してください。');
        }
        if ($status !== 200 || empty($body['ok'])) {
            throw new \RuntimeException('kamaho から食数を取得できませんでした（HTTP ' . $status . '）');
        }

        // kamaho の MealType::LABEL_SHORT_NIGHT
        $labels = [1 => '朝', 2 => '昼', 3 => '夜', 4 => '弁当'];
        $result = [];
        foreach ((array)($body['data']['rooms'] ?? []) as $roomName => $dates) {
            foreach ((array)$dates as $date => $counts) {
                foreach ($labels as $mealType => $label) {
                    $result[$date][(string)$roomName][$mealType] = (int)($counts[$label] ?? 0);
                }
            }
        }
        return $result;
    }

    /**
     * @param array<string, string>|null $form
     * @return array{0: int, 1: array<string, mixed>} [HTTP ステータス, JSON]
     */
    private function request(string $method, string $path, ?array $form = null, ?string $bearer = null): array
    {
        $ch = curl_init($this->baseUrl . $path);
        $headers = ['Accept: application/json'];
        if ($bearer !== null) {
            $headers[] = 'Authorization: Bearer ' . $bearer;
        }
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_TIMEOUT        => 30,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_HTTPHEADER     => $headers,
        ]);
        if ($method === 'POST') {
            curl_setopt($ch, CURLOPT_POST, true);
            curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($form ?? []));
        }
        $raw = curl_exec($ch);
        if ($raw === false) {
            $error = curl_error($ch);
            curl_close($ch);
            throw new \RuntimeException('kamaho への接続に失敗しました: ' . $error);
        }
        $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        $json = json_decode((string)$raw, true);

        return [$status, is_array($json) ? $json : []];
    }

    private static function base64url(string $bytes): string
    {
        return rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');
    }
}

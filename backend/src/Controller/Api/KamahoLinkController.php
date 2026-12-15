<?php
namespace App\Controller\Api;

use App\Controller\AppController;
use App\Repository\UserRepository;
use App\Service\CredentialCryptoService;
use App\Service\KamahoOAuthService;
use Cake\I18n\FrozenTime;

/**
 * 食数管理システム（kamaho）との連携。kamaho の許可画面で連携し、パスワードは受け取らない。
 *
 * POST /api/kamaho-link/start    → {"ok":true,"url":"<kamaho の許可画面>"}（画面はこの URL へ移る）
 * POST /api/kamaho-link/callback → 許可画面から戻ってきた code と state をトークンに換えて保存する
 * POST /api/kamaho-link/unlink   → kamaho 側で取り消して、保存しているトークンを消す
 */
class KamahoLinkController extends AppController
{
    private UserRepository $userRepository;
    private CredentialCryptoService $crypto;
    private KamahoOAuthService $oauth;

    public function initialize(): void
    {
        parent::initialize();
        $this->userRepository = new UserRepository();
        $this->crypto = new CredentialCryptoService();
        $this->oauth = new KamahoOAuthService();
    }

    public function start(): void
    {
        $user = $this->requireAuthenticatedUser();
        if ($user === null) {
            return;
        }
        if (!$this->oauth->isConfigured()) {
            $this->respond(503, ['ok' => false, 'message' => '食数管理システムとの連携が設定されていません。管理者に連絡してください。']);
            return;
        }

        $this->respond(200, ['ok' => true] + $this->oauth->authorizeUrl((int)$user['id']));
    }

    public function callback(): void
    {
        $user = $this->requireAuthenticatedUser();
        if ($user === null) {
            return;
        }
        $code  = (string)$this->request->getData('code', '');
        $state = (string)$this->request->getData('state', '');
        if ($code === '' || $state === '') {
            $this->respond(400, ['ok' => false, 'message' => '連携の手続きが正しくありません。もう一度ボタンから連携してください。']);
            return;
        }

        try {
            $token = $this->oauth->exchange((int)$user['id'], $code, $state);
        } catch (\RuntimeException $e) {
            $this->respond(400, ['ok' => false, 'message' => $e->getMessage()]);
            return;
        }

        try {
            $profile = $this->oauth->fetchProfile($token);
        } catch (\RuntimeException $e) {
            $this->oauth->revoke($token);
            $this->respond(502, ['ok' => false, 'message' => $e->getMessage()]);
            return;
        }
        $other = $this->userRepository->findByKamahoUserId($profile['kamaho_user_id']);
        if ($other && (int)$other->id !== (int)$user['id']) {
            $this->oauth->revoke($token);
            $this->respond(409, ['ok' => false, 'message' => 'この食数管理システムのアカウントは、別の利用者と連携済みです。']);
            return;
        }

        $entity = $this->userRepository->findById((int)$user['id']);
        $entity->kamaho_user_id = $profile['kamaho_user_id'];
        $old = $entity->kamaho_token_enc ?? null;
        $entity->kamaho_token_enc = $this->crypto->encrypt($token);
        $entity->kamaho_linked_at = FrozenTime::now();
        // 連携をパスワード方式からトークン方式に変えたので、残っているパスワードは消す
        $entity->kamaho_password_enc = null;
        if (!$this->userRepository->save($entity)) {
            $this->oauth->revoke($token);
            $this->respond(500, ['ok' => false, 'message' => '連携情報を保存できませんでした。']);
            return;
        }
        if ($old) {
            $this->revokeEncrypted($old);
        }

        $this->respond(200, ['ok' => true, 'kamaho_linked_at' => $entity->kamaho_linked_at->format('Y-m-d H:i:s')]);
    }

    public function unlink(): void
    {
        $user = $this->requireAuthenticatedUser();
        if ($user === null) {
            return;
        }
        $entity = $this->userRepository->findById((int)$user['id']);
        if (!empty($entity->kamaho_token_enc)) {
            $this->revokeEncrypted($entity->kamaho_token_enc);
        }
        $entity->kamaho_token_enc = null;
        $entity->kamaho_linked_at = null;
        $entity->kamaho_user_id = null;
        $this->userRepository->save($entity);

        $this->respond(200, ['ok' => true]);
    }

    private function revokeEncrypted(string $encrypted): void
    {
        try {
            $this->oauth->revoke($this->crypto->decrypt($encrypted));
        } catch (\Throwable $e) {
            // 復号できない古いトークンは kamaho 側で取り消せない。こちらで消すだけにする
        }
    }

    private function respond(int $status, array $body): void
    {
        $this->response = $this->response->withStatus($status);
        $this->set($body);
        $this->viewBuilder()->setOption('serialize', array_keys($body));
    }
}

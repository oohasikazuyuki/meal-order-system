<?php
use Migrations\AbstractMigration;

/**
 * api_token をハッシュ保存に切り替えるため、既存の平文トークンを無効化する。
 * 利用者は再ログインが必要。
 */
class InvalidatePlaintextApiTokens extends AbstractMigration
{
    public function up(): void
    {
        if (!$this->hasTable('users')) {
            return;
        }
        $this->execute('UPDATE users SET api_token = NULL, api_token_expires_at = NULL WHERE api_token IS NOT NULL');
    }

    public function down(): void
    {
        // 平文トークンは復元できない
    }
}

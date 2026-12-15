<?php
declare(strict_types=1);

use Migrations\AbstractMigration;

/**
 * 食数管理システム（kamaho）との連携で受け取ったアクセストークン（暗号化して持つ）。
 * パスワードは持たない。連携は kamaho の許可画面で行う。
 */
class AddKamahoTokenToUsers extends AbstractMigration
{
    public function change(): void
    {
        $table = $this->table('users');
        if (!$table->hasColumn('kamaho_token_enc')) {
            $table->addColumn('kamaho_token_enc', 'text', [
                'null' => true,
                'default' => null,
                'after' => 'kamaho_password_enc',
            ])->update();
        }
    }
}

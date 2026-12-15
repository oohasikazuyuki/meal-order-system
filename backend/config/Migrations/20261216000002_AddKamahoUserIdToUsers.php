<?php
declare(strict_types=1);

use Migrations\AbstractMigration;

/**
 * 食数管理システム（kamaho）のアカウントでログインするための対応付け（kamaho の i_id_user）。
 * 1人の kamaho アカウントは1人の利用者にだけ結び付く。
 */
class AddKamahoUserIdToUsers extends AbstractMigration
{
    public function change(): void
    {
        $table = $this->table('users');
        if (!$table->hasColumn('kamaho_user_id')) {
            $table->addColumn('kamaho_user_id', 'integer', [
                'null' => true,
                'default' => null,
                'after' => 'kamaho_login_id',
            ])->addIndex(['kamaho_user_id'], ['unique' => true, 'name' => 'idx_users_kamaho_user_id'])
              ->update();
        }
    }
}

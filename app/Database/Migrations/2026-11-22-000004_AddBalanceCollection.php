<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class AddBalanceCollection extends Migration
{
    public function up()
    {
        $this->forge->addColumn('transactions', [
            'balance_paid_at' => ['type' => 'DATETIME', 'null' => true, 'after' => 'paid_at'],
            'balance_method' => ['type' => 'VARCHAR', 'constraint' => 30, 'null' => true, 'after' => 'balance_paid_at'],
            'balance_collected_by' => ['type' => 'BIGINT', 'constraint' => 20, 'unsigned' => true, 'null' => true, 'after' => 'balance_method'],
        ]);
    }

    public function down()
    {
        $this->forge->dropColumn('transactions', ['balance_paid_at', 'balance_method', 'balance_collected_by']);
    }
}

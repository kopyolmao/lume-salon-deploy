<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class AddCheckoutSessionToTransactions extends Migration
{
    public function up()
    {
        $this->forge->addColumn('transactions', [
            'paymongo_checkout_session_id' => [
                'type' => 'VARCHAR',
                'constraint' => 100,
                'null' => true,
                'after' => 'paymongo_payment_intent_id',
            ],
        ]);
    }

    public function down()
    {
        $this->forge->dropColumn('transactions', 'paymongo_checkout_session_id');
    }
}

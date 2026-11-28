<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class CreateTransactions extends Migration
{
    public function up()
    {
        $this->forge->addField([
            'id' => ['type' => 'BIGINT', 'constraint' => 20, 'unsigned' => true, 'auto_increment' => true],
            'appointment_id' => ['type' => 'BIGINT', 'constraint' => 20, 'unsigned' => true],
            'total_amount' => ['type' => 'DECIMAL', 'constraint' => '10,2'],
            'deposit_percentage' => ['type' => 'DECIMAL', 'constraint' => '5,2', 'default' => 20.00],
            'deposit_amount' => ['type' => 'DECIMAL', 'constraint' => '10,2'],
            'remaining_balance' => ['type' => 'DECIMAL', 'constraint' => '10,2'],
            'paymongo_payment_intent_id' => ['type' => 'VARCHAR', 'constraint' => 100, 'null' => true],
            'paymongo_payment_id' => ['type' => 'VARCHAR', 'constraint' => 100, 'null' => true],
            'paymongo_refund_id' => ['type' => 'VARCHAR', 'constraint' => 100, 'null' => true],
            'payment_method' => ['type' => 'VARCHAR', 'constraint' => 50, 'null' => true],
            'paid_at' => ['type' => 'DATETIME', 'null' => true],
            'payment_status' => ['type' => 'ENUM', 'constraint' => ['unpaid', 'deposit_paid', 'fully_paid', 'refunded'], 'default' => 'unpaid'],
            'created_at' => ['type' => 'DATETIME', 'null' => true],
            'updated_at' => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addForeignKey('appointment_id', 'appointments', 'id', 'CASCADE', 'CASCADE');
        $this->forge->createTable('transactions');
    }

    public function down()
    {
        $this->forge->dropTable('transactions');
    }
}

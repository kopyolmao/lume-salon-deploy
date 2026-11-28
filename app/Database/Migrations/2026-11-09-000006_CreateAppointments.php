<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class CreateAppointments extends Migration
{
    public function up()
    {
        $this->forge->addField([
            'id' => ['type' => 'BIGINT', 'constraint' => 20, 'unsigned' => true, 'auto_increment' => true],
            'reference_number' => ['type' => 'VARCHAR', 'constraint' => 32],
            'customer_id' => ['type' => 'BIGINT', 'constraint' => 20, 'unsigned' => true],
            'stylist_id' => ['type' => 'BIGINT', 'constraint' => 20, 'unsigned' => true],
            'service_id' => ['type' => 'INT', 'constraint' => 10, 'unsigned' => true],
            'appointment_date' => ['type' => 'DATE'],
            'start_time' => ['type' => 'TIME'],
            'end_time' => ['type' => 'TIME'],
            'status' => ['type' => 'ENUM', 'constraint' => ['pending_payment', 'confirmed', 'in_progress', 'completed', 'cancelled'], 'default' => 'pending_payment'],
            'is_overtime' => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 0],
            'created_at' => ['type' => 'DATETIME', 'null' => true],
            'updated_at' => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey('reference_number');
        $this->forge->addKey(['appointment_date', 'stylist_id']);
        $this->forge->addForeignKey('customer_id', 'users', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('stylist_id', 'users', 'id', 'CASCADE', 'RESTRICT');
        $this->forge->addForeignKey('service_id', 'services', 'id', 'CASCADE', 'RESTRICT');
        $this->forge->createTable('appointments');
    }

    public function down()
    {
        $this->forge->dropTable('appointments');
    }
}

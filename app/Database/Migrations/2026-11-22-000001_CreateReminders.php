<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class CreateReminders extends Migration
{
    public function up()
    {
        $this->forge->addField([
            'id' => ['type' => 'BIGINT', 'constraint' => 20, 'unsigned' => true, 'auto_increment' => true],
            'appointment_id' => ['type' => 'BIGINT', 'constraint' => 20, 'unsigned' => true],
            'kind' => ['type' => 'ENUM', 'constraint' => ['24h', '1h', 'start']],
            'sent_at' => ['type' => 'DATETIME', 'null' => true],
            'created_at' => ['type' => 'DATETIME', 'null' => true],
            'updated_at' => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey(['appointment_id', 'kind']);
        $this->forge->addForeignKey('appointment_id', 'appointments', 'id', 'CASCADE', 'CASCADE');
        $this->forge->createTable('reminders');
    }

    public function down()
    {
        $this->forge->dropTable('reminders');
    }
}

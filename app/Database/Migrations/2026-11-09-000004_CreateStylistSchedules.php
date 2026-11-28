<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class CreateStylistSchedules extends Migration
{
    public function up()
    {
        $this->forge->addField([
            'id' => ['type' => 'BIGINT', 'constraint' => 20, 'unsigned' => true, 'auto_increment' => true],
            'stylist_id' => ['type' => 'BIGINT', 'constraint' => 20, 'unsigned' => true],
            'day_of_week' => ['type' => 'TINYINT', 'constraint' => 3, 'unsigned' => true],
            'start_time' => ['type' => 'TIME'],
            'end_time' => ['type' => 'TIME'],
            'is_working_day' => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 1],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey(['stylist_id', 'day_of_week']);
        $this->forge->addForeignKey('stylist_id', 'users', 'id', 'CASCADE', 'CASCADE');
        $this->forge->createTable('stylist_schedules');
    }

    public function down()
    {
        $this->forge->dropTable('stylist_schedules');
    }
}

<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class CreateStylistBlocks extends Migration
{
    public function up()
    {
        $this->forge->addField([
            'id' => ['type' => 'BIGINT', 'constraint' => 20, 'unsigned' => true, 'auto_increment' => true],
            'stylist_id' => ['type' => 'BIGINT', 'constraint' => 20, 'unsigned' => true],
            'block_date' => ['type' => 'DATE'],
            'start_time' => ['type' => 'TIME'],
            'end_time' => ['type' => 'TIME'],
            'reason' => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
            'created_by' => ['type' => 'BIGINT', 'constraint' => 20, 'unsigned' => true, 'null' => true],
            'created_at' => ['type' => 'DATETIME', 'null' => true],
            'updated_at' => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addKey(['stylist_id', 'block_date']);
        $this->forge->addForeignKey('stylist_id', 'users', 'id', 'CASCADE', 'CASCADE');
        $this->forge->createTable('stylist_blocks');
    }

    public function down()
    {
        $this->forge->dropTable('stylist_blocks');
    }
}

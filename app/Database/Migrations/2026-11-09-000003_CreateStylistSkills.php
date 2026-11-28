<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class CreateStylistSkills extends Migration
{
    public function up()
    {
        $this->forge->addField([
            'stylist_id' => ['type' => 'BIGINT', 'constraint' => 20, 'unsigned' => true],
            'service_id' => ['type' => 'INT', 'constraint' => 10, 'unsigned' => true],
        ]);
        $this->forge->addKey(['stylist_id', 'service_id'], true);
        $this->forge->addForeignKey('stylist_id', 'users', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('service_id', 'services', 'id', 'CASCADE', 'CASCADE');
        $this->forge->createTable('stylist_skills');
    }

    public function down()
    {
        $this->forge->dropTable('stylist_skills');
    }
}

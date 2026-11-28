<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Staff self-registration applications. A user row is created immediately,
 * but the account stays inactive until the owner approves the application.
 */
class CreateStaffApplications extends Migration
{
    public function up(): void
    {
        $this->forge->addField([
            'id' => ['type' => 'BIGINT', 'constraint' => 20, 'unsigned' => true, 'auto_increment' => true],
            'user_id' => ['type' => 'BIGINT', 'constraint' => 20, 'unsigned' => true],
            'requested_role' => ['type' => 'ENUM', 'constraint' => ['stylist', 'receptionist', 'manager'], 'default' => 'stylist'],
            'status' => ['type' => 'ENUM', 'constraint' => ['pending_email', 'pending_approval', 'approved', 'rejected'], 'default' => 'pending_email'],
            'reviewed_by' => ['type' => 'BIGINT', 'constraint' => 20, 'unsigned' => true, 'null' => true],
            'reviewed_at' => ['type' => 'DATETIME', 'null' => true],
            'created_at' => ['type' => 'DATETIME', 'null' => true],
            'updated_at' => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey('user_id');
        $this->forge->addKey('status');
        $this->forge->addForeignKey('user_id', 'users', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('reviewed_by', 'users', 'id', 'SET NULL', 'CASCADE');
        $this->forge->createTable('staff_applications', true);
    }

    public function down(): void
    {
        $this->forge->dropTable('staff_applications', true);
    }
}

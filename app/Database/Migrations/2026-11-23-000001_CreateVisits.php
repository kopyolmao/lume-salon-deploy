<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class CreateVisits extends Migration
{
    public function up()
    {
        $this->forge->addField([
            'id' => ['type' => 'BIGINT', 'constraint' => 20, 'unsigned' => true, 'auto_increment' => true],
            'reference_number' => ['type' => 'VARCHAR', 'constraint' => 32],
            'customer_id' => ['type' => 'BIGINT', 'constraint' => 20, 'unsigned' => true],
            'created_at' => ['type' => 'DATETIME', 'null' => true],
            'updated_at' => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey('reference_number');
        $this->forge->addKey('customer_id');
        $this->forge->addForeignKey('customer_id', 'users', 'id', 'CASCADE', 'CASCADE');
        $this->forge->createTable('visits');

        $this->forge->addColumn('appointments', [
            'visit_id' => ['type' => 'BIGINT', 'constraint' => 20, 'unsigned' => true, 'null' => true, 'after' => 'customer_id'],
        ]);
        $this->forge->addColumn('transactions', [
            'visit_id' => ['type' => 'BIGINT', 'constraint' => 20, 'unsigned' => true, 'null' => true, 'after' => 'appointment_id'],
        ]);

        $this->db->query(
            "INSERT INTO visits (reference_number, customer_id, created_at, updated_at)
             SELECT CONCAT('VS', LPAD(id, 12, '0')), customer_id, created_at, updated_at
             FROM appointments"
        );
        $this->db->query(
            'UPDATE appointments a
             JOIN visits v ON v.reference_number = CONCAT(\'VS\', LPAD(a.id, 12, \'0\'))
             SET a.visit_id = v.id'
        );
        $this->db->query(
            'UPDATE transactions t
             JOIN appointments a ON a.id = t.appointment_id
             SET t.visit_id = a.visit_id'
        );

        $this->db->query('ALTER TABLE appointments ADD INDEX appointments_visit_id (visit_id), ADD CONSTRAINT appointments_visit_id_fk FOREIGN KEY (visit_id) REFERENCES visits(id) ON DELETE CASCADE');
        $this->db->query('ALTER TABLE transactions ADD INDEX transactions_visit_id (visit_id), ADD CONSTRAINT transactions_visit_id_fk FOREIGN KEY (visit_id) REFERENCES visits(id) ON DELETE CASCADE');
    }

    public function down()
    {
        $this->db->query('ALTER TABLE transactions DROP FOREIGN KEY transactions_visit_id_fk, DROP INDEX transactions_visit_id');
        $this->db->query('ALTER TABLE appointments DROP FOREIGN KEY appointments_visit_id_fk, DROP INDEX appointments_visit_id');
        $this->forge->dropColumn('transactions', 'visit_id');
        $this->forge->dropColumn('appointments', 'visit_id');
        $this->forge->dropTable('visits');
    }
}

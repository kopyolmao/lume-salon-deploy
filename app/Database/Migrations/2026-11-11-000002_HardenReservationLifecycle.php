<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Adds an explicit payment deadline and lifecycle timestamps, the `expired`
 * appointment state, the wider payment states, and audit tables for webhook
 * events and checkout attempts.
 */
class HardenReservationLifecycle extends Migration
{
    public function up()
    {
        $this->forge->addColumn('appointments', [
            'payment_expires_at' => ['type' => 'DATETIME', 'null' => true, 'after' => 'status'],
            'confirmed_at' => ['type' => 'DATETIME', 'null' => true, 'after' => 'payment_expires_at'],
            'cancelled_at' => ['type' => 'DATETIME', 'null' => true, 'after' => 'confirmed_at'],
            'expired_at' => ['type' => 'DATETIME', 'null' => true, 'after' => 'cancelled_at'],
            'completed_at' => ['type' => 'DATETIME', 'null' => true, 'after' => 'expired_at'],
        ]);

        $this->forge->modifyColumn('appointments', [
            'status' => [
                'type' => 'ENUM',
                'constraint' => ['pending_payment', 'confirmed', 'in_progress', 'completed', 'cancelled', 'expired'],
                'default' => 'pending_payment',
            ],
        ]);

        $this->forge->modifyColumn('transactions', [
            'payment_status' => [
                'type' => 'ENUM',
                'constraint' => [
                    'unpaid', 'checkout_pending', 'deposit_paid', 'fully_paid',
                    'payment_failed', 'expired', 'refund_pending', 'partially_refunded', 'refunded',
                ],
                'default' => 'unpaid',
            ],
        ]);

        $this->forge->addField([
            'id' => ['type' => 'BIGINT', 'constraint' => 20, 'unsigned' => true, 'auto_increment' => true],
            'event_id' => ['type' => 'VARCHAR', 'constraint' => 100],
            'event_type' => ['type' => 'VARCHAR', 'constraint' => 100],
            'appointment_id' => ['type' => 'BIGINT', 'constraint' => 20, 'unsigned' => true, 'null' => true],
            'transaction_id' => ['type' => 'BIGINT', 'constraint' => 20, 'unsigned' => true, 'null' => true],
            'received_at' => ['type' => 'DATETIME'],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey('event_id');
        $this->forge->createTable('payment_events');

        $this->forge->addField([
            'id' => ['type' => 'BIGINT', 'constraint' => 20, 'unsigned' => true, 'auto_increment' => true],
            'transaction_id' => ['type' => 'BIGINT', 'constraint' => 20, 'unsigned' => true],
            'checkout_session_id' => ['type' => 'VARCHAR', 'constraint' => 100],
            'checkout_url' => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
            'amount' => ['type' => 'DECIMAL', 'constraint' => '10,2'],
            'status' => ['type' => 'ENUM', 'constraint' => ['created', 'paid', 'failed', 'expired'], 'default' => 'created'],
            'created_at' => ['type' => 'DATETIME', 'null' => true],
            'updated_at' => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey('checkout_session_id');
        $this->forge->addKey('transaction_id');
        $this->forge->createTable('payment_attempts');

        // Backfill existing rows so the deadline is explicit from now on.
        $this->db->query("UPDATE appointments SET payment_expires_at = DATE_ADD(created_at, INTERVAL 15 MINUTE) WHERE status = 'pending_payment'");
        $this->db->query("UPDATE appointments SET confirmed_at = created_at WHERE status IN ('confirmed','in_progress','completed')");
        $this->db->query("UPDATE appointments SET cancelled_at = updated_at WHERE status = 'cancelled'");

        $this->db->query('ALTER TABLE appointments ADD INDEX appointments_expiry_lookup (status, payment_expires_at)');
    }

    public function down()
    {
        $this->db->query("UPDATE appointments SET status = 'cancelled' WHERE status = 'expired'");
        $this->db->query("UPDATE transactions SET payment_status = 'unpaid' WHERE payment_status IN ('checkout_pending','payment_failed','expired','refund_pending','partially_refunded')");

        $this->forge->dropTable('payment_attempts');
        $this->forge->dropTable('payment_events');

        $this->forge->modifyColumn('transactions', [
            'payment_status' => [
                'type' => 'ENUM',
                'constraint' => ['unpaid', 'deposit_paid', 'fully_paid', 'refunded'],
                'default' => 'unpaid',
            ],
        ]);

        $this->forge->modifyColumn('appointments', [
            'status' => [
                'type' => 'ENUM',
                'constraint' => ['pending_payment', 'confirmed', 'in_progress', 'completed', 'cancelled'],
                'default' => 'pending_payment',
            ],
        ]);

        $this->db->query('ALTER TABLE appointments DROP INDEX appointments_expiry_lookup');
        $this->forge->dropColumn('appointments', ['payment_expires_at', 'confirmed_at', 'cancelled_at', 'expired_at', 'completed_at']);
    }
}

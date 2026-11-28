<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class AddNoShowStatus extends Migration
{
    public function up()
    {
        $this->forge->modifyColumn('appointments', [
            'status' => [
                'type' => 'ENUM',
                'constraint' => ['pending_payment', 'confirmed', 'in_progress', 'completed', 'cancelled', 'expired', 'no_show'],
                'default' => 'pending_payment',
            ],
        ]);
    }

    public function down()
    {
        $this->db->query("UPDATE appointments SET status = 'cancelled' WHERE status = 'no_show'");

        $this->forge->modifyColumn('appointments', [
            'status' => [
                'type' => 'ENUM',
                'constraint' => ['pending_payment', 'confirmed', 'in_progress', 'completed', 'cancelled', 'expired'],
                'default' => 'pending_payment',
            ],
        ]);
    }
}

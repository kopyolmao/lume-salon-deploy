<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class AddStartedAtToAppointments extends Migration
{
    public function up()
    {
        $this->forge->addColumn('appointments', [
            'started_at' => ['type' => 'DATETIME', 'null' => true, 'after' => 'confirmed_at'],
        ]);
    }

    public function down()
    {
        $this->forge->dropColumn('appointments', 'started_at');
    }
}

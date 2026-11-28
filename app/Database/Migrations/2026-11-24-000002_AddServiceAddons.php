<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Optional add-ons belong to one service and extend its duration and price.
 * Prices are salon defaults; the owner can adjust them in the database until
 * add-on management is added to the service catalog.
 */
class AddServiceAddons extends Migration
{
    private array $addons = [
        'menu-rebond-color' => [
            ['Hair gloss', 300.00, 20],
            ['Bond builder', 400.00, 15],
            ['Scalp massage', 150.00, 10],
        ],
        'menu-rebond-treatment' => [
            ['Hair gloss', 300.00, 20],
            ['Bond builder', 400.00, 15],
            ['Bang trim', 100.00, 10],
        ],
        'menu-rebond-cellophane' => [
            ['Hair gloss', 300.00, 20],
            ['Deep conditioning mask', 350.00, 20],
            ['Scalp massage', 150.00, 10],
        ],
        'menu-brazilian-blow-out' => [
            ['Hair gloss', 300.00, 20],
            ['Bond builder', 400.00, 15],
            ['Deep conditioning mask', 350.00, 20],
        ],
        'menu-brazilian-botox' => [
            ['Hair gloss', 300.00, 20],
            ['Bond builder', 400.00, 15],
            ['Scalp massage', 150.00, 10],
        ],
        'menu-scalp-treatment' => [
            ['Scalp exfoliation', 200.00, 15],
            ['Hair mask', 250.00, 15],
            ['Extended scalp massage', 200.00, 15],
        ],
        'menu-manicure' => [
            ['Gel polish', 200.00, 20],
            ['Nail art', 150.00, 15],
            ['Gel removal', 100.00, 10],
            ['Hand scrub & massage', 150.00, 15],
        ],
        'menu-pedicure' => [
            ['Gel polish', 200.00, 20],
            ['Nail art', 150.00, 15],
            ['Gel removal', 100.00, 10],
            ['Callus removal', 150.00, 15],
            ['Paraffin wax', 200.00, 15],
        ],
        'menu-foot-spa-pedicure' => [
            ['Gel polish', 200.00, 20],
            ['Nail art', 150.00, 15],
            ['Callus removal', 150.00, 15],
            ['Paraffin wax', 200.00, 15],
        ],
        'menu-nail-gel' => [
            ['Nail art', 150.00, 15],
            ['Gel removal', 100.00, 10],
            ['Nail repair', 100.00, 10],
        ],
        'menu-nail-extension' => [
            ['Nail art', 150.00, 15],
            ['Gel removal', 100.00, 10],
            ['Nail repair', 100.00, 10],
        ],
        'menu-haircut-men' => [
            ['Hair wash & blow dry', 150.00, 15],
            ['Scalp massage', 150.00, 10],
        ],
        'menu-haircut-women' => [
            ['Blow dry & style', 250.00, 20],
            ['Hair gloss', 300.00, 20],
            ['Scalp massage', 150.00, 10],
            ['Bang trim', 100.00, 10],
        ],
    ];

    public function up()
    {
        $this->forge->addField([
            'id' => ['type' => 'INT', 'constraint' => 10, 'unsigned' => true, 'auto_increment' => true],
            'service_id' => ['type' => 'INT', 'constraint' => 10, 'unsigned' => true],
            'name' => ['type' => 'VARCHAR', 'constraint' => 100],
            'price' => ['type' => 'DECIMAL', 'constraint' => '10,2'],
            'duration_minutes' => ['type' => 'INT', 'constraint' => 10, 'unsigned' => true, 'default' => 0],
            'is_active' => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 1],
            'created_at' => ['type' => 'DATETIME', 'null' => true],
            'updated_at' => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addKey('service_id');
        $this->forge->addForeignKey('service_id', 'services', 'id', 'CASCADE', 'CASCADE');
        $this->forge->createTable('service_addons');

        $this->forge->addField([
            'id' => ['type' => 'BIGINT', 'constraint' => 20, 'unsigned' => true, 'auto_increment' => true],
            'appointment_id' => ['type' => 'BIGINT', 'constraint' => 20, 'unsigned' => true],
            'addon_id' => ['type' => 'INT', 'constraint' => 10, 'unsigned' => true, 'null' => true],
            'name' => ['type' => 'VARCHAR', 'constraint' => 100],
            'price' => ['type' => 'DECIMAL', 'constraint' => '10,2'],
            'duration_minutes' => ['type' => 'INT', 'constraint' => 10, 'unsigned' => true, 'default' => 0],
            'created_at' => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addKey('appointment_id');
        $this->forge->addForeignKey('appointment_id', 'appointments', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('addon_id', 'service_addons', 'id', 'SET NULL', 'CASCADE');
        $this->forge->createTable('appointment_addons');

        $now = date('Y-m-d H:i:s');

        foreach ($this->addons as $slug => $items) {
            $service = $this->db->table('services')->where('slug', $slug)->get()->getRowArray();

            if (! $service) {
                continue;
            }

            foreach ($items as [$name, $price, $minutes]) {
                $exists = $this->db->table('service_addons')
                    ->where('service_id', (int) $service['id'])
                    ->where('name', $name)
                    ->countAllResults() > 0;

                if ($exists) {
                    continue;
                }

                $this->db->table('service_addons')->insert([
                    'service_id' => (int) $service['id'],
                    'name' => $name,
                    'price' => $price,
                    'duration_minutes' => $minutes,
                    'is_active' => 1,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        }
    }

    public function down()
    {
        $this->forge->dropTable('appointment_addons', true);
        $this->forge->dropTable('service_addons', true);
    }
}

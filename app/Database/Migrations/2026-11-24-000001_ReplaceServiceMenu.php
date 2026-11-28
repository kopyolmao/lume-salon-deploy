<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class ReplaceServiceMenu extends Migration
{
    private array $services = [
        ['name' => 'Rebond with Color', 'slug' => 'menu-rebond-color', 'description' => 'Rebond treatment with color.', 'duration_minutes' => 240, 'price' => 1999.00, 'skill_source' => 'hair-color'],
        ['name' => 'Rebond with Treatment', 'slug' => 'menu-rebond-treatment', 'description' => 'Rebond treatment with hair treatment.', 'duration_minutes' => 210, 'price' => 1500.00, 'skill_source' => 'hair-color'],
        ['name' => 'Rebond with Cellophane', 'slug' => 'menu-rebond-cellophane', 'description' => 'Rebond treatment with cellophane.', 'duration_minutes' => 210, 'price' => 1800.00, 'skill_source' => 'hair-color'],
        ['name' => 'Brazilian Blow Out', 'slug' => 'menu-brazilian-blow-out', 'description' => 'Brazilian blow out hair treatment.', 'duration_minutes' => 120, 'price' => 999.00, 'skill_source' => 'hair-color'],
        ['name' => 'Brazilian Botox', 'slug' => 'menu-brazilian-botox', 'description' => 'Brazilian botox hair treatment.', 'duration_minutes' => 120, 'price' => 999.00, 'skill_source' => 'hair-color'],
        ['name' => 'Scalp Treatment', 'slug' => 'menu-scalp-treatment', 'description' => 'A restorative scalp treatment.', 'duration_minutes' => 60, 'price' => 499.00, 'skill_source' => 'facial'],
        ['name' => 'Manicure', 'slug' => 'menu-manicure', 'description' => 'Manicure service.', 'duration_minutes' => 30, 'price' => 150.00, 'skill_source' => 'manicure'],
        ['name' => 'Pedicure', 'slug' => 'menu-pedicure', 'description' => 'Pedicure service.', 'duration_minutes' => 30, 'price' => 180.00, 'skill_source' => 'pedicure'],
        ['name' => 'Foot Spa with Pedicure', 'slug' => 'menu-foot-spa-pedicure', 'description' => 'Foot spa with pedicure.', 'duration_minutes' => 60, 'price' => 499.00, 'skill_source' => 'pedicure'],
        ['name' => 'Nail Gel', 'slug' => 'menu-nail-gel', 'description' => 'Nail gel service.', 'duration_minutes' => 60, 'price' => 499.00, 'skill_source' => 'manicure'],
        ['name' => 'Nail Extension', 'slug' => 'menu-nail-extension', 'description' => 'Nail extension service.', 'duration_minutes' => 120, 'price' => 999.00, 'skill_source' => 'manicure'],
        ['name' => 'Haircut - Men', 'slug' => 'menu-haircut-men', 'description' => 'Men’s haircut.', 'duration_minutes' => 30, 'price' => 150.00, 'skill_source' => 'haircut'],
        ['name' => 'Haircut - Women', 'slug' => 'menu-haircut-women', 'description' => 'Women’s haircut.', 'duration_minutes' => 45, 'price' => 200.00, 'skill_source' => 'haircut'],
    ];

    public function up()
    {
        $now = date('Y-m-d H:i:s');
        $legacySkills = $this->db->table('stylist_skills ss')
            ->select('s.slug, ss.stylist_id')
            ->join('services s', 's.id = ss.service_id')
            ->whereIn('s.slug', ['hair-color', 'facial', 'manicure', 'pedicure', 'haircut'])
            ->get()
            ->getResultArray();
        $skillsByService = [];

        foreach ($legacySkills as $skill) {
            $skillsByService[$skill['slug']][] = (int) $skill['stylist_id'];
        }

        $this->db->table('services')
            ->where('is_active', 1)
            ->update(['is_active' => 0, 'updated_at' => $now]);

        foreach ($this->services as $service) {
            $existing = $this->db->table('services')
                ->where('slug', $service['slug'])
                ->get()
                ->getRowArray();

            if ($existing) {
                $serviceId = (int) $existing['id'];
                $this->db->table('services')->where('id', $serviceId)->update([
                    'name' => $service['name'],
                    'description' => $service['description'],
                    'duration_minutes' => $service['duration_minutes'],
                    'price' => $service['price'],
                    'is_active' => 1,
                    'updated_at' => $now,
                ]);
            } else {
                $this->db->table('services')->insert([
                    'name' => $service['name'],
                    'slug' => $service['slug'],
                    'description' => $service['description'],
                    'duration_minutes' => $service['duration_minutes'],
                    'price' => $service['price'],
                    'is_active' => 1,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
                $serviceId = (int) $this->db->insertID();
            }

            foreach ($skillsByService[$service['skill_source']] ?? [] as $stylistId) {
                $skillExists = $this->db->table('stylist_skills')
                    ->where('stylist_id', $stylistId)
                    ->where('service_id', $serviceId)
                    ->countAllResults() > 0;

                if (! $skillExists) {
                    $this->db->table('stylist_skills')->insert([
                        'stylist_id' => $stylistId,
                        'service_id' => $serviceId,
                    ]);
                }
            }
        }
    }

    public function down()
    {
        $now = date('Y-m-d H:i:s');
        $menuSlugs = array_column($this->services, 'slug');

        $this->db->table('services')
            ->whereIn('slug', $menuSlugs)
            ->update(['is_active' => 0, 'updated_at' => $now]);

        $this->db->table('services')
            ->whereIn('slug', ['haircut', 'hair-color', 'manicure', 'pedicure', 'facial'])
            ->update(['is_active' => 1, 'updated_at' => $now]);
    }
}

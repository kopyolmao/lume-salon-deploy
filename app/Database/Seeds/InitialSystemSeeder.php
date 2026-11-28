<?php

namespace App\Database\Seeds;

use CodeIgniter\Database\Seeder;

class InitialSystemSeeder extends Seeder
{
    public function run()
    {
        // shortcut: shared demo password; override seed.adminEmail/seed.adminPassword and change staff passwords before deploying.
        $password = password_hash(env('seed.adminPassword', 'Password123!'), PASSWORD_DEFAULT);
        $now = date('Y-m-d H:i:s');

        $users = [
            ['email' => env('seed.adminEmail', 'admin@salon.test'), 'first_name' => 'Cherry', 'last_name' => 'Salvador', 'phone' => '0000000000', 'role' => 'superadmin'],
            ['email' => 'jacob@salon.test', 'first_name' => 'Jacob', 'last_name' => 'Bruce', 'phone' => '09170000101', 'role' => 'stylist'],
            ['email' => 'james@salon.test', 'first_name' => 'James', 'last_name' => 'Finch', 'phone' => '09170000102', 'role' => 'stylist'],
            ['email' => 'keziah@salon.test', 'first_name' => 'Keziah', 'last_name' => 'Valentine', 'phone' => '09170000103', 'role' => 'stylist'],
            ['email' => 'martin@salon.test', 'first_name' => 'Martin', 'last_name' => 'Hewitt', 'phone' => '09170000104', 'role' => 'stylist'],
            ['email' => 'aman@salon.test', 'first_name' => 'Aman', 'last_name' => 'Hilton', 'phone' => '09170000105', 'role' => 'stylist'],
            ['email' => 'customer@salon.test', 'first_name' => 'Isabella', 'last_name' => 'Cruz', 'phone' => '09170000003', 'role' => 'customer'],
        ];

        foreach ($users as $user) {
            if ($this->db->table('users')->where('email', $user['email'])->countAllResults() > 0) {
                continue;
            }

            $this->db->table('users')->insert($user + [
                'password_hash' => $password,
                'is_active' => 1,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        $services = [
            ['name' => 'Rebond with Color', 'slug' => 'menu-rebond-color', 'description' => 'Rebond treatment with color.', 'duration_minutes' => 240, 'price' => 1999.00],
            ['name' => 'Rebond with Treatment', 'slug' => 'menu-rebond-treatment', 'description' => 'Rebond treatment with hair treatment.', 'duration_minutes' => 210, 'price' => 1500.00],
            ['name' => 'Rebond with Cellophane', 'slug' => 'menu-rebond-cellophane', 'description' => 'Rebond treatment with cellophane.', 'duration_minutes' => 210, 'price' => 1800.00],
            ['name' => 'Brazilian Blow Out', 'slug' => 'menu-brazilian-blow-out', 'description' => 'Brazilian blow out hair treatment.', 'duration_minutes' => 120, 'price' => 999.00],
            ['name' => 'Brazilian Botox', 'slug' => 'menu-brazilian-botox', 'description' => 'Brazilian botox hair treatment.', 'duration_minutes' => 120, 'price' => 999.00],
            ['name' => 'Scalp Treatment', 'slug' => 'menu-scalp-treatment', 'description' => 'A restorative scalp treatment.', 'duration_minutes' => 60, 'price' => 499.00],
            ['name' => 'Manicure', 'slug' => 'menu-manicure', 'description' => 'Manicure service.', 'duration_minutes' => 30, 'price' => 150.00],
            ['name' => 'Pedicure', 'slug' => 'menu-pedicure', 'description' => 'Pedicure service.', 'duration_minutes' => 30, 'price' => 180.00],
            ['name' => 'Foot Spa with Pedicure', 'slug' => 'menu-foot-spa-pedicure', 'description' => 'Foot spa with pedicure.', 'duration_minutes' => 60, 'price' => 499.00],
            ['name' => 'Nail Gel', 'slug' => 'menu-nail-gel', 'description' => 'Nail gel service.', 'duration_minutes' => 60, 'price' => 499.00],
            ['name' => 'Nail Extension', 'slug' => 'menu-nail-extension', 'description' => 'Nail extension service.', 'duration_minutes' => 120, 'price' => 999.00],
            ['name' => 'Haircut - Men', 'slug' => 'menu-haircut-men', 'description' => 'Men’s haircut.', 'duration_minutes' => 30, 'price' => 150.00],
            ['name' => 'Haircut - Women', 'slug' => 'menu-haircut-women', 'description' => 'Women’s haircut.', 'duration_minutes' => 45, 'price' => 200.00],
        ];

        foreach ($services as $service) {
            if ($this->db->table('services')->where('slug', $service['slug'])->countAllResults() === 0) {
                $this->db->table('services')->insert($service + [
                    'is_active' => 1,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        }

        $serviceIds = array_column(
            $this->db->table('services')->select('id, slug')->get()->getResultArray(),
            'id',
            'slug'
        );

        $userIds = array_column(
            $this->db->table('users')->select('id, email')->get()->getResultArray(),
            'id',
            'email'
        );

        $menuSlugs = array_column($services, 'slug');
        $skills = [
            'jacob@salon.test' => $menuSlugs,
            'james@salon.test' => $menuSlugs,
            'keziah@salon.test' => $menuSlugs,
            'martin@salon.test' => $menuSlugs,
            'aman@salon.test' => $menuSlugs,
        ];

        foreach ($skills as $email => $slugs) {
            foreach ($slugs as $slug) {
                $stylistId = (int) $userIds[$email];
                $serviceId = (int) $serviceIds[$slug];

                if ($this->db->table('stylist_skills')->where('stylist_id', $stylistId)->where('service_id', $serviceId)->countAllResults() === 0) {
                    $this->db->table('stylist_skills')->insert([
                        'stylist_id' => $stylistId,
                        'service_id' => $serviceId,
                    ]);
                }
            }
        }

        foreach (['jacob@salon.test', 'james@salon.test', 'keziah@salon.test', 'martin@salon.test', 'aman@salon.test'] as $email) {
            $stylistId = (int) $userIds[$email];

            for ($day = 0; $day <= 6; $day++) {
                if ($this->db->table('stylist_schedules')->where('stylist_id', $stylistId)->where('day_of_week', $day)->countAllResults() > 0) {
                    continue;
                }

                $this->db->table('stylist_schedules')->insert([
                    'stylist_id' => $stylistId,
                    'day_of_week' => $day,
                    'start_time' => '09:00:00',
                    'end_time' => '18:00:00',
                    'is_working_day' => $day === 0 ? 0 : 1,
                ]);
            }
        }

        $this->seedDemoAppointments($userIds, $serviceIds, $now);
    }

    private function seedDemoAppointments(array $userIds, array $serviceIds, string $now): void
    {
        $customerId = (int) $userIds['customer@salon.test'];
        $stylistId = (int) $userIds['jacob@salon.test'];
        $serviceId = (int) $serviceIds['haircut'];

        $demos = [
            ['BKDEMO0001', date('Y-m-d'), '10:00:00', '10:30:00', 'confirmed', 'deposit_paid'],
            ['BKDEMO0002', date('Y-m-d', strtotime('+1 day')), '13:00:00', '13:30:00', 'pending_payment', 'unpaid'],
        ];

        foreach ($demos as [$reference, $date, $start, $end, $status, $paymentStatus]) {
            if ($this->db->table('appointments')->where('reference_number', $reference)->countAllResults() > 0) {
                continue;
            }

            $this->db->table('appointments')->insert([
                'reference_number' => $reference,
                'customer_id' => $customerId,
                'stylist_id' => $stylistId,
                'service_id' => $serviceId,
                'appointment_date' => $date,
                'start_time' => $start,
                'end_time' => $end,
                'status' => $status,
                'payment_expires_at' => $status === 'pending_payment' ? date('Y-m-d H:i:s', strtotime($now) + 15 * 60) : null,
                'confirmed_at' => $status === 'confirmed' ? $now : null,
                'is_overtime' => 0,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            $appointmentId = (int) $this->db->insertID();

            $this->db->table('transactions')->insert([
                'appointment_id' => $appointmentId,
                'total_amount' => 500.00,
                'deposit_percentage' => 20.00,
                'deposit_amount' => 100.00,
                'remaining_balance' => 400.00,
                'payment_status' => $paymentStatus,
                'paid_at' => $paymentStatus === 'deposit_paid' ? $now : null,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }
}

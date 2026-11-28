<?php

namespace App\Controllers;

use App\Models\ServiceModel;

class Home extends BaseController
{
    public function index()
    {
        $services = (new ServiceModel())
            ->where('is_active', 1)
            ->orderBy('name', 'ASC')
            ->findAll();
        $cartIds = array_values(array_unique(array_filter(
            array_map('intval', (array) session('booking_cart_service_ids')),
            static fn (int $id): bool => $id > 0
        )));

        return view('public/landing', [
            'title' => 'LUMÉ Beauty Studio',
            'services' => $services,
            'cartServiceIds' => $cartIds,
            'cartServices' => array_values(array_filter(
                $services,
                static fn (array $service): bool => in_array((int) $service['id'], $cartIds, true)
            )),
        ]);
    }

    public function readme(): string
    {
        return view('home', ['readme' => file_get_contents(ROOTPATH . 'README.md')]);
    }
}

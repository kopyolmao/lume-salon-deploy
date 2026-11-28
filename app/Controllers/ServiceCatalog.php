<?php

namespace App\Controllers;

use App\Models\ServiceModel;
use App\Services\AuditService;

class ServiceCatalog extends BaseController
{
    public function index(): string
    {
        $model = new ServiceModel();

        if (! $this->canManage()) {
            $model->where('is_active', 1);
        }

        $services = $model->orderBy('is_active', 'DESC')->orderBy('name', 'ASC')->paginate(24);

        return view('services/index', [
            'title' => 'Services',
            'services' => $services,
            'pager' => service('pager'),
            'canManage' => $this->canManage(),
        ]);
    }

    public function create()
    {
        return view('services/form', [
            'title' => 'New service',
            'service' => null,
        ]);
    }

    public function edit($id = null)
    {
        $service = (new ServiceModel())->find((int) $id);

        if (! $service) {
            return redirect()->to('/services')->with('error', 'Service not found.');
        }

        return view('services/form', [
            'title' => 'Edit ' . $service['name'],
            'service' => $service,
        ]);
    }

    public function store()
    {
        return $this->save(null);
    }

    public function update($id = null)
    {
        $service = (new ServiceModel())->find((int) $id);

        if (! $service) {
            return redirect()->to('/services')->with('error', 'Service not found.');
        }

        return $this->save((int) $service['id']);
    }

    public function toggle($id = null)
    {
        $model = new ServiceModel();
        $service = $model->find((int) $id);

        if (! $service) {
            return redirect()->to('/services')->with('error', 'Service not found.');
        }

        $active = ! (int) $service['is_active'];
        $model->update((int) $service['id'], ['is_active' => $active ? 1 : 0]);

        (new AuditService())->record(
            $active ? 'service.activated' : 'service.deactivated',
            (int) session('user_id'),
            'service',
            (int) $service['id'],
            ['name' => $service['name']]
        );

        return redirect()->to('/services')->with(
            'success',
            $active ? 'Service is active again.' : 'Service removed from booking.'
        );
    }

    private function save(?int $id)
    {
        if (! $this->validate([
            'name' => [
                'label' => 'Service name',
                'rules' => 'required|max_length[150]',
                'errors' => [
                    'required' => 'Enter a service name.',
                    'max_length' => 'Keep the service name under 150 characters.',
                ],
            ],
            'description' => [
                'label' => 'Description',
                'rules' => 'permit_empty|max_length[2000]',
                'errors' => ['max_length' => 'Keep the description under 2000 characters.'],
            ],
            'duration_minutes' => [
                'label' => 'Duration',
                'rules' => 'required|is_natural_no_zero|greater_than_equal_to[15]|less_than_equal_to[480]',
                'errors' => [
                    'required' => 'Enter a duration in minutes.',
                    'is_natural_no_zero' => 'Enter a whole number of minutes.',
                    'greater_than_equal_to' => 'Use at least 15 minutes.',
                    'less_than_equal_to' => 'Keep the duration under 480 minutes.',
                ],
            ],
            'price' => [
                'label' => 'Price',
                'rules' => 'required|decimal|greater_than[0]',
                'errors' => [
                    'required' => 'Enter the service price.',
                    'decimal' => 'Enter a valid price.',
                    'greater_than' => 'The price must be greater than zero.',
                ],
            ],
        ])) {
            return redirect()->back()->withInput()->with('errors', $this->validator->getErrors());
        }

        $model = new ServiceModel();
        $data = [
            'name' => trim((string) $this->request->getPost('name')),
            'description' => trim((string) $this->request->getPost('description')) ?: null,
            'duration_minutes' => (int) $this->request->getPost('duration_minutes'),
            'price' => (string) $this->request->getPost('price'),
        ];

        if ($id === null) {
            $data['slug'] = $this->uniqueSlug($data['name']);
            $data['is_active'] = 1;
        }

        $saved = $id === null ? $model->insert($data) : $model->update($id, $data);

        if (! $saved) {
            return redirect()->back()->withInput()->with('error', 'Could not save the service.');
        }

        $serviceId = $id ?? (int) $model->getInsertID();

        (new AuditService())->record(
            $id === null ? 'service.created' : 'service.updated',
            (int) session('user_id'),
            'service',
            $serviceId,
            ['name' => $data['name']]
        );

        return redirect()->to('/services')->with('success', $id === null ? 'Service added.' : 'Service updated.');
    }

    private function canManage(): bool
    {
        return in_array(session('role'), ['superadmin', 'manager'], true);
    }

    private function uniqueSlug(string $name): string
    {
        $base = url_title($name, '-', true) ?: 'service';
        $slug = $base;
        $suffix = 2;

        while ((new ServiceModel())->where('slug', $slug)->countAllResults() > 0) {
            $slug = $base . '-' . $suffix++;
        }

        return $slug;
    }
}

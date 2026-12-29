<?php

namespace App\Services\Customer;

use App\Models\Customer;
use App\Models\CustomerAddress;
use App\Models\User;
use App\Services\Audit\ActivityLogService;
use App\Services\Branch\BranchScopeService;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

class CustomerService
{
    public function __construct(
        private readonly ActivityLogService $audit,
        private readonly BranchScopeService $scope,
    ) {}

    public function list(array $filters, User $actor): LengthAwarePaginator
    {
        $query = Customer::query()->with(['branch', 'addresses']);
        $this->applyScope($query, $actor);

        if (! empty($filters['search'])) {
            $s = $filters['search'];
            $query->where(function ($q) use ($s) {
                $q->where('name', 'like', "%{$s}%")
                    ->orWhere('phone', 'like', "%{$s}%")
                    ->orWhere('email', 'like', "%{$s}%");
            });
        }
        if (! empty($filters['status'])) $query->where('status', $filters['status']);
        if (! empty($filters['branch_id'])) $query->where('branch_id', $filters['branch_id']);

        return $query->latest()->paginate(min((int) ($filters['per_page'] ?? 15), 100));
    }

    public function findForActor(Customer $customer, User $actor): Customer
    {
        if (! $this->isAccessible($customer, $actor)) {
            throw new AccessDeniedHttpException('Forbidden.');
        }
        return $customer->load(['branch', 'addresses']);
    }

    public function create(array $data, Request $request): Customer
    {
        return DB::transaction(function () use ($data, $request) {
            $actor = $request->user();
            $scopedBranchId = $this->scope->accessibleModuleBranchId($actor, 'customers');
            $branchId = $data['branch_id'] ?? null;
            if ($scopedBranchId) {
                if ($branchId && $branchId !== $scopedBranchId) {
                    throw new AccessDeniedHttpException('Forbidden.');
                }
                $branchId = $scopedBranchId;
            }

            $customer = Customer::query()->create([
                'branch_id' => $branchId,
                'name' => $data['name'],
                'phone' => $data['phone'] ?? null,
                'email' => $data['email'] ?? null,
                'status' => $data['status'] ?? 'active',
                'notes' => $data['notes'] ?? null,
            ]);

            foreach ($data['addresses'] ?? [] as $addressData) {
                $this->createAddressRecord($customer, $addressData);
            }

            $customer->load(['branch', 'addresses']);
            $this->audit->log($actor?->id, 'customers.create', 'customers', $customer, null, $this->safe($customer), $request);
            return $customer;
        });
    }

    public function update(Customer $customer, array $data, Request $request): Customer
    {
        return DB::transaction(function () use ($customer, $data, $request) {
            $this->findForActor($customer, $request->user());
            $old = $this->safe($customer);
            $payload = collect($data)->only(['name', 'phone', 'email', 'status', 'notes'])->toArray();

            if (array_key_exists('branch_id', $data)) {
                $scopedBranchId = $this->scope->accessibleModuleBranchId($request->user(), 'customers');
                $branchId = $data['branch_id'];
                if ($scopedBranchId && $branchId && $branchId !== $scopedBranchId) {
                    throw new AccessDeniedHttpException('Forbidden.');
                }
                $payload['branch_id'] = $scopedBranchId ?: $branchId;
            }

            $customer->fill($payload)->save();
            $customer->load(['branch', 'addresses']);
            $this->audit->log($request->user()?->id, 'customers.update', 'customers', $customer, $old, $this->safe($customer), $request);
            return $customer;
        });
    }

    public function setStatus(Customer $customer, string $status, Request $request): Customer
    {
        $this->findForActor($customer, $request->user());
        $old = $this->safe($customer);
        $customer->update(['status' => $status]);
        $customer->load(['branch', 'addresses']);
        $this->audit->log($request->user()?->id, 'customers.status_update', 'customers', $customer, $old, $this->safe($customer), $request);
        return $customer;
    }

    public function listAddresses(Customer $customer, User $actor, array $filters = []): LengthAwarePaginator
    {
        $this->findForActor($customer, $actor);
        return $customer->addresses()->latest()->paginate(min((int) ($filters['per_page'] ?? 15), 100));
    }

    public function createAddress(Customer $customer, array $data, Request $request): CustomerAddress
    {
        return DB::transaction(function () use ($customer, $data, $request) {
            $this->findForActor($customer, $request->user());
            $address = $this->createAddressRecord($customer, $data);
            $this->audit->log($request->user()?->id, 'customer_addresses.create', 'customers', $address, null, $address->toArray(), $request);
            return $address;
        });
    }

    public function updateAddress(Customer $customer, CustomerAddress $address, array $data, Request $request): CustomerAddress
    {
        return DB::transaction(function () use ($customer, $address, $data, $request) {
            $this->findForActor($customer, $request->user());
            if ($address->customer_id !== $customer->id) {
                throw new AccessDeniedHttpException('Forbidden.');
            }
            $old = $address->toArray();
            $payload = collect($data)->only([
                'label', 'type', 'contact_name', 'contact_phone', 'address_line',
                'city', 'township', 'region', 'latitude', 'longitude', 'is_default',
            ])->toArray();
            $address->fill($payload)->save();
            if (! empty($data['is_default'])) {
                $this->unsetOtherDefaults($customer, $address->id);
            }
            $this->audit->log($request->user()?->id, 'customer_addresses.update', 'customers', $address, $old, $address->fresh()->toArray(), $request);
            return $address->fresh();
        });
    }

    public function deleteAddress(Customer $customer, CustomerAddress $address, Request $request): void
    {
        DB::transaction(function () use ($customer, $address, $request) {
            $this->findForActor($customer, $request->user());
            if ($address->customer_id !== $customer->id) {
                throw new AccessDeniedHttpException('Forbidden.');
            }
            $old = $address->toArray();
            $address->delete();
            $this->audit->log($request->user()?->id, 'customer_addresses.delete', 'customers', $address, $old, null, $request);
        });
    }

    private function createAddressRecord(Customer $customer, array $data): CustomerAddress
    {
        $address = $customer->addresses()->create(collect($data)->only([
            'label', 'type', 'contact_name', 'contact_phone', 'address_line',
            'city', 'township', 'region', 'latitude', 'longitude', 'is_default',
        ])->toArray());
        if (! empty($data['is_default'])) {
            $this->unsetOtherDefaults($customer, $address->id);
        }
        return $address;
    }

    private function unsetOtherDefaults(Customer $customer, string $keepAddressId): void
    {
        $customer->addresses()->whereKeyNot($keepAddressId)->update(['is_default' => false]);
    }

    private function applyScope($query, User $actor): void
    {
        $scopedBranchId = $this->scope->accessibleModuleBranchId($actor, 'customers');
        if (! $scopedBranchId) return;

        $query->where(function ($q) use ($scopedBranchId) {
            $q->where('branch_id', $scopedBranchId)
                ->orWhereNull('branch_id')
                ->orWhereHas('senderParcels', fn ($p) => $p->where('branch_id', $scopedBranchId))
                ->orWhereHas('receiverParcels', fn ($p) => $p->where('branch_id', $scopedBranchId));
        });
    }

    private function isAccessible(Customer $customer, User $actor): bool
    {
        $scopedBranchId = $this->scope->accessibleModuleBranchId($actor, 'customers');
        if (! $scopedBranchId) return true;
        if ($customer->branch_id === null || $customer->branch_id === $scopedBranchId) return true;

        return $customer->senderParcels()->where('branch_id', $scopedBranchId)->exists()
            || $customer->receiverParcels()->where('branch_id', $scopedBranchId)->exists();
    }

    private function safe(Customer $customer): array
    {
        return $customer->only(['id', 'branch_id', 'name', 'phone', 'email', 'status', 'notes']);
    }
}

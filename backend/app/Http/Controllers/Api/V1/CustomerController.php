<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Customer\StoreCustomerRequest;
use App\Http\Requests\Customer\UpdateCustomerRequest;
use App\Http\Resources\CustomerResource;
use App\Models\Customer;
use App\Services\Customer\CustomerService;
use App\Support\ApiResponse;
use Illuminate\Http\Request;

class CustomerController extends Controller
{
    public function __construct(private readonly CustomerService $customers) {}

    public function index(Request $request)
    {
        $paginator = $this->customers->list($request->only(['search', 'status', 'branch_id', 'per_page']), $request->user());
        $paginator->setCollection($paginator->getCollection()->map(fn ($c) => (new CustomerResource($c))->toArray($request)));
        return ApiResponse::success($paginator, 'Customers retrieved successfully.');
    }

    public function store(StoreCustomerRequest $request)
    {
        $customer = $this->customers->create($request->validated(), $request);
        return ApiResponse::success(new CustomerResource($customer), 'Customer created successfully.', 201);
    }

    public function show(Request $request, Customer $customer)
    {
        $customer = $this->customers->findForActor($customer, $request->user());
        return ApiResponse::success(new CustomerResource($customer), 'Customer retrieved successfully.');
    }

    public function update(UpdateCustomerRequest $request, Customer $customer)
    {
        $customer = $this->customers->update($customer, $request->validated(), $request);
        return ApiResponse::success(new CustomerResource($customer), 'Customer updated successfully.');
    }

    public function destroy(Request $request, Customer $customer)
    {
        $customer = $this->customers->setStatus($customer, 'inactive', $request);
        return ApiResponse::success(new CustomerResource($customer), 'Customer deactivated successfully.');
    }

    public function activate(Request $request, Customer $customer)
    {
        $customer = $this->customers->setStatus($customer, 'active', $request);
        return ApiResponse::success(new CustomerResource($customer), 'Customer activated successfully.');
    }
}

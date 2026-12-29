<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Customer\StoreCustomerAddressRequest;
use App\Http\Requests\Customer\UpdateCustomerAddressRequest;
use App\Http\Resources\CustomerAddressResource;
use App\Models\Customer;
use App\Models\CustomerAddress;
use App\Services\Customer\CustomerService;
use App\Support\ApiResponse;
use Illuminate\Http\Request;

class CustomerAddressController extends Controller
{
    public function __construct(private readonly CustomerService $customers) {}

    public function index(Request $request, Customer $customer)
    {
        $paginator = $this->customers->listAddresses($customer, $request->user(), $request->only(['per_page']));
        $paginator->setCollection($paginator->getCollection()->map(fn ($a) => (new CustomerAddressResource($a))->toArray($request)));
        return ApiResponse::success($paginator, 'Customer addresses retrieved successfully.');
    }

    public function store(StoreCustomerAddressRequest $request, Customer $customer)
    {
        $address = $this->customers->createAddress($customer, $request->validated(), $request);
        return ApiResponse::success(new CustomerAddressResource($address), 'Customer address created successfully.', 201);
    }

    public function update(UpdateCustomerAddressRequest $request, Customer $customer, CustomerAddress $address)
    {
        $address = $this->customers->updateAddress($customer, $address, $request->validated(), $request);
        return ApiResponse::success(new CustomerAddressResource($address), 'Customer address updated successfully.');
    }

    public function destroy(Request $request, Customer $customer, CustomerAddress $address)
    {
        $this->customers->deleteAddress($customer, $address, $request);
        return ApiResponse::success(null, 'Customer address deleted successfully.');
    }
}

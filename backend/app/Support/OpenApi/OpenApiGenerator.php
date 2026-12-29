<?php

namespace App\Support\OpenApi;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use ReflectionMethod;
use ReflectionNamedType;

class OpenApiGenerator
{
    private const TAG_DESCRIPTIONS = [
        'auth' => 'Sanctum authentication, session and personal access token management',
        'setup' => 'One-time locked setup and setup status',
        'health' => 'API health check',
        'business-settings' => 'Business profile and operational settings',
        'branches' => 'Branch management',
        'users' => 'User management',
        'roles' => 'Role management',
        'permissions' => 'Dynamic permission catalog',
        'customers' => 'Customers and addresses',
        'parcels' => 'Parcels and status histories',
        'shipments' => 'Shipments and branch transfers',
        'deliveries' => 'Deliveries and assignments',
        'duty-sessions' => 'Staff duty sessions',
        'delivery-tracking-sessions' => 'Delivery tracking sessions',
        'staff-locations' => 'GPS location recording and history',
        'tracking-settings' => 'Dynamic tracking settings',
        'payments' => 'Payments and financial income',
        'expenses' => 'Expenses and approvals',
        'cash-closings' => 'Daily branch cash closings',
        'reports' => 'Reports and CSV exports',
        'activity-logs' => 'Branch-scoped audit activity logs',
        'dashboard' => 'Branch-scoped operational dashboard overview',
        'attendances' => 'Employee attendance check-in/check-out and records',
        'notifications' => 'Database notifications and alert read/manage APIs',
        'notification-settings' => 'Dynamic global and branch notification settings',
    ];

    private const QUERY_FILTERS = [
        'branches' => ['search' => 'string', 'status' => 'string', 'per_page' => 'integer'],
        'users' => ['search' => 'string', 'status' => 'string', 'branch_id' => 'string', 'per_page' => 'integer'],
        'roles' => ['search' => 'string', 'per_page' => 'integer'],
        'permissions' => ['search' => 'string', 'module' => 'string', 'per_page' => 'integer'],
        'customers' => ['search' => 'string', 'status' => 'string', 'branch_id' => 'string', 'per_page' => 'integer'],
        'parcels' => ['search' => 'string', 'status' => 'string', 'branch_id' => 'string', 'from' => 'string', 'to' => 'string', 'per_page' => 'integer'],
        'shipments' => ['search' => 'string', 'status' => 'string', 'branch_id' => 'string', 'from' => 'string', 'to' => 'string', 'per_page' => 'integer'],
        'deliveries' => ['search' => 'string', 'status' => 'string', 'branch_id' => 'string', 'from' => 'string', 'to' => 'string', 'per_page' => 'integer'],
        'duty-sessions' => ['status' => 'string', 'user_id' => 'string', 'branch_id' => 'string', 'per_page' => 'integer'],
        'delivery-tracking-sessions' => ['status' => 'string', 'user_id' => 'string', 'branch_id' => 'string', 'per_page' => 'integer'],
        'staff-locations' => ['user_id' => 'string', 'branch_id' => 'string', 'from' => 'string', 'to' => 'string', 'per_page' => 'integer'],
        'payments' => ['search' => 'string', 'status' => 'string', 'type' => 'string', 'method' => 'string', 'branch_id' => 'string', 'parcel_id' => 'string', 'delivery_id' => 'string', 'from' => 'string', 'to' => 'string', 'per_page' => 'integer'],
        'expenses' => ['search' => 'string', 'status' => 'string', 'category' => 'string', 'branch_id' => 'string', 'from' => 'string', 'to' => 'string', 'per_page' => 'integer'],
        'cash-closings' => ['status' => 'string', 'branch_id' => 'string', 'business_date' => 'string', 'per_page' => 'integer'],
        'reports' => ['branch_id' => 'string', 'user_id' => 'string', 'from' => 'string', 'to' => 'string'],
        'activity-logs' => ['search' => 'string', 'module' => 'string', 'action' => 'string', 'user_id' => 'string', 'branch_id' => 'string', 'record_type' => 'string', 'record_id' => 'string', 'from' => 'string', 'to' => 'string', 'per_page' => 'integer'],
        'dashboard' => ['branch_id' => 'string'],
        'attendances' => ['user_id' => 'string', 'branch_id' => 'string', 'status' => 'string', 'from' => 'string', 'to' => 'string', 'per_page' => 'integer'],
        'notifications' => ['unread_only' => 'boolean', 'event_key' => 'string', 'branch_id' => 'string', 'user_id' => 'string', 'from' => 'string', 'to' => 'string', 'per_page' => 'integer'],
        'notification-settings' => ['branch_id' => 'string'],
    ];

    public function generate(): array
    {
        $routes = collect(Route::getRoutes()->getRoutes())
            ->filter(fn ($route) => str_starts_with($route->uri(), 'api/v1/'))
            ->sortBy('uri')
            ->values();

        $paths = [];
        $tags = [];
        $operationIds = [];

        foreach ($routes as $route) {
            $path = '/' . Str::after($route->uri(), 'api/v1/');
            $method = strtolower(explode('|', $route->methods()[0])[0]);
            $middleware = collect(app('router')->gatherRouteMiddleware($route))->map(fn ($m) => (string) $m)->values();
            $permission = $this->extractPermission($middleware);
            $authenticated = $middleware->contains(fn ($m) => str_contains($m, 'auth:sanctum') || str_contains($m, 'Authenticate:sanctum'));
            $action = (string) $route->getActionName();
            [$controller, $controllerMethod] = $this->parseAction($action);
            $tag = Str::before(ltrim($path, '/'), '/');
            $tags[$tag] = self::TAG_DESCRIPTIONS[$tag] ?? Str::headline($tag);

            $id = $this->operationId($method, $path);
            $base = $id;
            $suffix = 2;
            while (isset($operationIds[$id])) {
                $id = $base . $suffix++;
            }
            $operationIds[$id] = true;

            $operation = [
                'tags' => [$tag],
                'summary' => Str::headline($controllerMethod ?? $tag),
                'operationId' => $id,
                'x-controller-action' => $action,
            ];
            if ($permission) {
                $operation['x-required-permission'] = $permission;
                $operation['x-permission-module'] = Str::before($permission, '.');
                $operation['x-dynamic-rbac'] = true;
            }
            if ($authenticated) {
                $operation['security'] = [['bearerAuth' => []]];
            } else {
                $operation['security'] = [];
                $operation['x-public'] = true;
            }

            $parameters = $this->pathParameters($path);
            if ($method === 'get' && ! str_contains($path, '{')) {
                foreach (self::QUERY_FILTERS[$tag] ?? [] as $name => $type) {
                    $parameters[] = [
                        'name' => $name,
                        'in' => 'query',
                        'required' => false,
                        'schema' => ['type' => $type],
                    ];
                }
            }
            if (in_array($method, ['post', 'put', 'patch', 'delete'], true) && $authenticated) {
                $parameters[] = [
                    'name' => 'Idempotency-Key',
                    'in' => 'header',
                    'required' => false,
                    'description' => 'Optional client-generated key (1-128 characters: A-Za-z0-9._:-). Successful responses are cached for 24 hours and replayed on retries with the same key.',
                    'schema' => ['type' => 'string', 'maxLength' => 128],
                ];
            }
            if ($parameters) {
                $operation['parameters'] = $parameters;
            }

            $body = $this->requestBody($controller, $controllerMethod);
            if ($body) {
                $operation['requestBody'] = $body;
            }

            $successStatus = in_array($controllerMethod, ['store', 'checkIn'], true) ? '201' : '200';
            $successResponse = $path === '/reports/export/{report}'
                ? [
                    'description' => 'CSV file download.',
                    'content' => ['text/csv' => ['schema' => ['type' => 'string']]],
                ]
                : [
                    'description' => 'Successful response.',
                    'content' => ['application/json' => [
                        'schema' => ['$ref' => '#/components/schemas/SuccessResponse'],
                    ]],
                ];
            $operation['responses'] = [
                $successStatus => $successResponse,
                '429' => ['$ref' => '#/components/responses/TooManyRequests'],
            ];
            if (in_array($method, ['post', 'put', 'patch', 'delete'], true) && $authenticated) {
                $operation['responses']['400'] = ['$ref' => '#/components/responses/InvalidIdempotencyKey'];
                $operation['responses']['409'] = ['$ref' => '#/components/responses/IdempotencyConflict'];
            }
            if ($authenticated) {
                $operation['responses']['401'] = ['$ref' => '#/components/responses/Unauthorized'];
            }
            if ($permission) {
                $operation['responses']['403'] = ['$ref' => '#/components/responses/Forbidden'];
            }
            if ($body || in_array($method, ['get', 'delete'], true)) {
                $operation['responses']['422'] = ['$ref' => '#/components/responses/ValidationError'];
            }
            if (str_contains($path, '{')) {
                $operation['responses']['404'] = ['$ref' => '#/components/responses/NotFound'];
            }
            if ($path === '/health') {
                $operation['responses']['503'] = [
                    'description' => 'One or more API dependencies (database/cache) are unavailable.',
                    'content' => ['application/json' => ['schema' => ['$ref' => '#/components/schemas/ErrorResponse']]],
                ];
            }

            $paths[$path][$method] = $operation;
        }

        ksort($paths);
        ksort($tags);

        return [
            'openapi' => '3.1.0',
            'info' => [
                'title' => 'Royal Management System API',
                'version' => '1.0.0',
                'description' => 'Backend REST API for Royal Management System. All business endpoints require a Sanctum bearer token and a dynamic module.action permission; branch data access is restricted unless the actor holds <module>.view_all. Rate limit: 120 requests per minute per user or IP.',
            ],
            'servers' => [
                ['url' => '/api/v1', 'description' => 'Version 1 API'],
            ],
            'security' => [['bearerAuth' => []]],
            'tags' => collect($tags)->map(fn ($description, $name) => ['name' => $name, 'description' => $description])->values()->all(),
            'paths' => $paths,
            'components' => $this->components(),
            'x-api-conventions' => [
                'authentication' => 'Sanctum personal access tokens via Authorization: Bearer <token>',
                'authorization' => 'Dynamic module.action permission middleware; no hardcoded role checks',
                'branch_scope' => 'BranchScopeService uses <module>.view_all for unrestricted branch access',
                'response_envelope' => ['success' => 'boolean', 'message' => 'string', 'data' => 'mixed', 'meta' => 'pagination metadata (optional)', 'links' => 'pagination links (optional)'],
                'broadcasting' => 'Private Reverb-ready channels authorized by dynamic permissions and record ownership',
                'response_headers' => 'X-Request-Id, X-API-Version: v1, Cache-Control: no-store, private, X-Content-Type-Options: nosniff; replays include X-Idempotent-Replay: true',
                'idempotency' => 'Optional Idempotency-Key header on authenticated mutating requests (POST/PUT/PATCH/DELETE) replays the cached 2xx response for 24 hours; 400 on invalid key, 409 on concurrent execution',
            ],
        ];
    }

    private function extractPermission($middleware): ?string
    {
        foreach ($middleware as $m) {
            if (preg_match('/(?:^permission:|EnsurePermission:)(.+)$/', $m, $matches)) {
                return $matches[1];
            }
        }
        return null;
    }

    private function parseAction(string $action): array
    {
        if (str_contains($action, '@')) {
            [$class, $method] = explode('@', $action, 2);
            return [$class, $method];
        }
        return [null, null];
    }

    private function operationId(string $method, string $path): string
    {
        $parts = preg_split('/[^a-zA-Z0-9]+/', trim($path, '/'), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        return $method . implode('', array_map(fn ($p) => ucfirst(strtolower($p)), $parts));
    }

    private function pathParameters(string $path): array
    {
        preg_match_all('/\{(\w+)\??\}/', $path, $matches);
        $params = [];
        foreach ($matches[1] as $name) {
            $schema = ['type' => 'string'];
            if ($name === 'report') {
                $schema['enum'] = ['overview', 'branches', 'finance', 'employees', 'attendance', 'location-activity'];
            } elseif ($name === 'token') {
                $schema = ['type' => 'integer', 'minimum' => 1];
            } else {
                $schema['format'] = 'uuid';
            }
            $params[] = [
                'name' => $name,
                'in' => 'path',
                'required' => true,
                'schema' => $schema,
            ];
        }
        return $params;
    }

    private function requestBody(?string $controller, ?string $method): ?array
    {
        if (! $controller || ! $method || ! class_exists($controller) || ! method_exists($controller, $method)) {
            return null;
        }

        $reflection = new ReflectionMethod($controller, $method);
        foreach ($reflection->getParameters() as $parameter) {
            $type = $parameter->getType();
            if (! $type instanceof ReflectionNamedType || is_subclass_of($type->getName(), FormRequest::class) === false) {
                continue;
            }
            $requestClass = $type->getName();
            $schema = ['type' => 'object', 'x-form-request' => $requestClass];
            try {
                $rules = (new $requestClass())->rules();
                $properties = [];
                $required = [];
                foreach ($rules as $field => $fieldRules) {
                    if (str_contains((string) $field, '.')) {
                        continue;
                    }
                    foreach ((array) $fieldRules as $rule) {
                        $ruleString = (string) $rule;
                        if (str_contains($ruleString, 'required') && ! str_contains($ruleString, 'sometimes')) {
                            $required[] = $field;
                        }
                    }
                    $properties[$field] = $this->rulesToSchema((array) $fieldRules);
                }
                if ($properties) {
                    $schema['properties'] = $properties;
                }
                if ($required) {
                    $schema['required'] = array_values(array_unique($required));
                }
            } catch (\Throwable) {
                // Keep the generic object schema if rules cannot be evaluated outside a request lifecycle.
            }
            return [
                'required' => true,
                'content' => ['application/json' => ['schema' => $schema]],
            ];
        }
        return null;
    }

    private function rulesToSchema(array $rules): array
    {
        $schema = [];
        foreach ($rules as $rule) {
            $parts = explode(':', (string) $rule, 2);
            $name = $parts[0];
            $arg = $parts[1] ?? '';
            switch ($name) {
                case 'string':
                case 'uuid':
                case 'email':
                case 'date':
                case 'datetime':
                case 'url':
                case 'boolean':
                case 'integer':
                case 'numeric':
                case 'array':
                case 'file':
                case 'image':
                    $type = match ($name) {
                        'boolean' => 'boolean',
                        'integer' => 'integer',
                        'numeric' => 'number',
                        'array' => 'array',
                        default => 'string',
                    };
                    $schema['type'] = $type;
                    if ($name === 'uuid') $schema['format'] = 'uuid';
                    if ($name === 'email') $schema['format'] = 'email';
                    if ($name === 'date' || $name === 'datetime') $schema['format'] = 'date-time';
                    break;
                case 'in':
                    $values = str_getcsv($arg, ',', '"');
                    $schema['enum'] = array_values(array_filter($values, fn ($v) => $v !== ''));
                    $schema['type'] = $schema['type'] ?? 'string';
                    break;
                case 'min':
                    if (is_numeric($arg)) $schema['minimum'] = (float) $arg;
                    break;
                case 'max':
                    if (is_numeric($arg) && ($schema['type'] ?? null) === 'string') $schema['maxLength'] = (int) $arg;
                    elseif (is_numeric($arg)) $schema['maximum'] = (float) $arg;
                    break;
            }
        }
        return $schema ?: ['type' => 'string'];
    }

    private function components(): array
    {
        $json = 'application/json';
        return [
            'securitySchemes' => [
                'bearerAuth' => [
                    'type' => 'http',
                    'scheme' => 'bearer',
                    'bearerFormat' => 'Sanctum personal access token',
                    'description' => 'Obtain a token from POST /auth/login and send it as Authorization: Bearer <token>.',
                ],
            ],
            'schemas' => [
                'SuccessResponse' => [
                    'type' => 'object',
                    'required' => ['success', 'message'],
                    'properties' => [
                        'success' => ['type' => 'boolean', 'const' => true],
                        'message' => ['type' => 'string'],
                        'data' => ['type' => ['object', 'array', 'null']],
                        'meta' => ['$ref' => '#/components/schemas/PaginationMeta'],
                        'links' => [
                            'type' => 'object',
                            'properties' => [
                                'next' => ['type' => ['string', 'null']],
                                'prev' => ['type' => ['string', 'null']],
                            ],
                        ],
                    ],
                ],
                'PaginationMeta' => [
                    'type' => 'object',
                    'properties' => [
                        'current_page' => ['type' => 'integer'],
                        'per_page' => ['type' => 'integer'],
                        'total' => ['type' => 'integer'],
                        'last_page' => ['type' => 'integer'],
                    ],
                ],
                'ErrorResponse' => [
                    'type' => 'object',
                    'required' => ['success', 'message'],
                    'properties' => [
                        'success' => ['type' => 'boolean', 'const' => false],
                        'message' => ['type' => 'string'],
                        'errors' => ['type' => 'object', 'additionalProperties' => ['type' => 'array', 'items' => ['type' => 'string']]],
                    ],
                ],
                'ActivityLog' => [
                    'type' => 'object',
                    'properties' => [
                        'id' => ['type' => 'string', 'format' => 'uuid'],
                        'user_id' => ['type' => ['string', 'null'], 'format' => 'uuid'],
                        'branch_id' => ['type' => ['string', 'null'], 'format' => 'uuid'],
                        'action' => ['type' => 'string'],
                        'module' => ['type' => 'string'],
                        'record_type' => ['type' => ['string', 'null']],
                        'record_id' => ['type' => ['string', 'null']],
                        'old_values' => ['type' => ['object', 'null']],
                        'new_values' => ['type' => ['object', 'null']],
                        'ip_address' => ['type' => ['string', 'null']],
                        'user_agent' => ['type' => ['string', 'null']],
                        'occurred_at' => ['type' => ['string', 'null'], 'format' => 'date-time'],
                        'user' => ['type' => ['object', 'null']],
                        'branch' => ['type' => ['object', 'null']],
                    ],
                ],
            ],
            'responses' => [
                'Unauthorized' => [
                    'description' => 'Authentication required or token invalid.',
                    'content' => [$json => ['schema' => ['$ref' => '#/components/schemas/ErrorResponse']]],
                ],
                'Forbidden' => [
                    'description' => 'Missing dynamic permission or cross-branch access denied.',
                    'content' => [$json => ['schema' => ['$ref' => '#/components/schemas/ErrorResponse']]],
                ],
                'NotFound' => [
                    'description' => 'Resource not found.',
                    'content' => [$json => ['schema' => ['$ref' => '#/components/schemas/ErrorResponse']]],
                ],
                'ValidationError' => [
                    'description' => 'Validation failed.',
                    'content' => [$json => ['schema' => ['$ref' => '#/components/schemas/ErrorResponse']]],
                ],
                'TooManyRequests' => [
                    'description' => 'Rate limit exceeded (120 requests per minute).',
                    'content' => [$json => ['schema' => ['$ref' => '#/components/schemas/ErrorResponse']]],
                ],
                'InvalidIdempotencyKey' => [
                    'description' => 'The provided Idempotency-Key header is invalid.',
                    'content' => [$json => ['schema' => ['$ref' => '#/components/schemas/ErrorResponse']]],
                ],
                'IdempotencyConflict' => [
                    'description' => 'Another request with the same Idempotency-Key is currently in progress.',
                    'content' => [$json => ['schema' => ['$ref' => '#/components/schemas/ErrorResponse']]],
                ],
            ],
        ];
    }
}

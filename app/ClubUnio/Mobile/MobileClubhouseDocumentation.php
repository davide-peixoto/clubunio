<?php

namespace App\ClubUnio\Mobile;

final class MobileClubhouseDocumentation
{
    public function specification(): array
    {
        $text = ['type' => 'string'];
        $date = $text + ['format' => 'date'];
        $id = ['type' => 'integer', 'minimum' => 1];
        $revision = $id + ['description' => 'Echo the latest revision. Stale writes return 422.'];
        $slots = ['type' => 'array', 'maxItems' => 8, 'items' => $this->object([
            'start' => $text + ['pattern' => '^([01][0-9]|2[0-3]):[0-5][0-9]$'],
            'end' => $text + ['pattern' => '^([01][0-9]|2[0-3]):[0-5][0-9]$'], 'overnight' => ['type' => 'boolean'],
        ], ['start', 'end', 'overnight'])];
        $opening = $this->object(['title' => $text + ['maxLength' => 160], 'starts_on' => $date,
            'ends_on' => $date + ['nullable' => true], 'weekdays' => ['type' => 'array', 'maxItems' => 7, 'uniqueItems' => true,
                'items' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 7], 'description' => 'ISO weekdays; empty means a one-off opening.'],
            'intervals' => $slots, 'active' => ['type' => 'boolean'], 'revision' => $revision,
            'scope' => $text + ['enum' => ['all', 'this', 'future']], 'on' => $date], ['title', 'starts_on', 'weekdays', 'intervals', 'active']);
        $menu = $this->object(['title_de' => $text + ['maxLength' => 160], 'title_en' => $text + ['nullable' => true, 'maxLength' => 160],
            'body_de' => $text + ['maxLength' => 20000, 'nullable' => true], 'body_en' => $text + ['maxLength' => 20000, 'nullable' => true],
            'valid_from' => $date, 'valid_until' => $date, 'channels' => ['type' => 'array', 'uniqueItems' => true, 'maxItems' => 2,
                'items' => $text + ['enum' => ['web', 'app']]], 'revision' => $revision], ['title_de', 'valid_from', 'valid_until', 'channels']);
        $schemas = ['OpeningInput' => $opening, 'MenuInput' => $menu, 'Revision' => $this->object(['revision' => $revision], ['revision']),
            'ExceptionInput' => $this->object(['date' => $date, 'closed' => ['type' => 'boolean'], 'intervals' => $slots,
                'note' => $text + ['nullable' => true, 'maxLength' => 500], 'revision' => ['type' => 'integer', 'minimum' => 0]], ['date', 'closed', 'intervals', 'revision']),
            'Capabilities' => $this->object(array_fill_keys(['manage', 'hours_write', 'menus_write', 'menus_publish', 'admin', 'request_create', 'request_manage', 'request_approve'], ['type' => 'boolean'])),
            'PublicMenu' => $this->object(['id' => $id, 'title' => $text, 'body' => $text, 'has_document' => ['type' => 'boolean'],
                'valid_from' => $date, 'valid_until' => $date, 'language_fallback' => ['type' => 'boolean']]),
            'Overview' => $this->object(['timezone' => $text, 'as_of' => $text + ['format' => 'date-time'], 'date' => $date,
                'open_now' => ['type' => 'boolean'], 'open_until' => $text + ['format' => 'date-time', 'nullable' => true],
                'next_opening' => $text + ['format' => 'date-time', 'nullable' => true], 'next_opening_search_until' => $date,
                'days' => ['type' => 'array', 'items' => $this->object(['date' => $date, 'exception' => ['type' => 'boolean'],
                    'intervals' => ['type' => 'array', 'items' => $this->object(['start' => $text + ['format' => 'date-time'], 'end' => $text + ['format' => 'date-time']])]])],
                'menus' => ['type' => 'array', 'items' => ['$ref' => '#/components/schemas/PublicMenu']], 'capabilities' => ['$ref' => '#/components/schemas/Capabilities']]),
        ];
        $schemas['StructuredContent'] = $this->object(['version' => ['type' => 'integer', 'enum' => [1]],
            'sections' => ['type' => 'array', 'items' => $this->object(['title' => $text,
                'items' => ['type' => 'array', 'items' => $this->object(['name' => $text, 'description' => $text + ['nullable' => true],
                    'price_chf' => $text + ['nullable' => true, 'pattern' => '^\\d+\\.\\d{2}$'],
                    'allergens' => ['type' => 'array', 'items' => $text], 'dietary' => ['type' => 'array', 'items' => $text]],
                    ['name', 'description', 'price_chf', 'allergens', 'dietary'])]], ['title', 'items'])]], ['version', 'sections']);
        $schemas['MenuInput']['properties']['structured_content'] = ['$ref' => '#/components/schemas/StructuredContent'];
        $schemas['PublicMenu']['properties']['structured_content'] = ['$ref' => '#/components/schemas/StructuredContent'];
        $schemas['ImportApply'] = $this->object(['revision' => $revision, 'reviewed' => ['type' => 'boolean', 'enum' => [true]],
            'content' => ['$ref' => '#/components/schemas/StructuredContent']], ['revision', 'reviewed', 'content']);
        $schemas['ClubhouseRequestInput'] = $this->object(['request_key' => $text + ['format' => 'uuid',
            'description' => 'Stable per draft and payload. Identical retries return the same request; changed payload returns 409.'],
            'kind' => $text + ['enum' => ['inquiry', 'reservation']], 'resource_id' => $id + ['nullable' => true],
            'starts_at' => $text + ['format' => 'date-time', 'nullable' => true], 'ends_at' => $text + ['format' => 'date-time', 'nullable' => true],
            'people' => $id + ['maximum' => 10000], 'subject' => $text + ['maxLength' => 160], 'message' => $text + ['maxLength' => 10000],
            'contact_name' => $text + ['maxLength' => 160], 'contact_email' => $text + ['format' => 'email', 'maxLength' => 254],
            'contact_phone' => $text + ['nullable' => true, 'maxLength' => 80], 'special_opening_requested' => ['type' => 'boolean']],
            ['request_key', 'kind', 'people', 'subject', 'message', 'contact_name', 'contact_email']);
        $schemas['ClubhouseRequestAction'] = $this->object(['revision' => $revision, 'reply' => $text + ['maxLength' => 10000],
            'approve_special_opening' => ['type' => 'boolean'], 'special_opening_reason' => $text + ['maxLength' => 500]], ['revision']);
        $prefix = '/api/mobile/v1/clubs/{tenant}/clubhouse';
        $paths = [];
        $definitions = [
            ['', 'get', 'Published app content, current opening status and personal capabilities', null, 'Overview'],
            ['/manage', 'get', 'Working copies, opening rules, exceptions and lookup statuses; requires clubhouse view rights', null, null],
            ['/resources', 'get', 'Request capabilities, resources and lookup statuses; does not grant menu draft access', null, null],
            ['/requests', 'get', 'Paginated personal requests, or authorized management scope; filters are tenant bound', null, null],
            ['/requests', 'post', 'Create an enquiry or reservation request; reservation requires resource and paired offset date-times. No capacity is consumed before confirmation.', 'ClubhouseRequestInput', null],
            ['/requests/{request}', 'get', 'Own request or authorized processing view, with thread and allowed operations', null, null],
            ['/requests/{request}/actions/{operation}', 'post', 'Fresh operation-specific rights, optimistic revision and locked capacity check; general enquiries never consume capacity', 'ClubhouseRequestAction', null],
            ['/menus/{menu}/imports', 'post', 'Explicit paid AI import to durable review draft; never publishes automatically and never retries uncertain provider work blindly', 'import-upload', null],
            ['/imports/{import}', 'get', 'Authorized bounded import status and editable extracted content', null, null],
            ['/imports/{import}/original', 'get', 'Authorized private source file; no Azure storage locator is disclosed', null, 'binary'],
            ['/menus/{menu}/imports/{import}/apply', 'post', 'Apply reviewed structured content to menu working copy only', 'ImportApply', null],
            ['/openings', 'post', 'Create a one-off or weekly opening; requires hours_write', 'OpeningInput', null],
            ['/openings/{opening}', 'patch', 'Edit all, one or future occurrences; revision required', 'OpeningInput', null],
            ['/exceptions', 'post', 'Replace one entire day; revision 0 creates, existing revision updates', 'ExceptionInput', null],
            ['/exceptions/{exception}', 'delete', 'Revert an exception with an audit record', 'Revision', null],
            ['/menus', 'post', 'Create a draft without publication; requires menus_write', 'MenuInput', null],
            ['/menus/{menu}', 'patch', 'Edit working copy; the previous published snapshot remains unchanged', 'MenuInput', null],
            ['/menus/{menu}/pdf', 'get', 'Read active published app PDF, or authorized draft with draft=1', null, 'pdf'],
            ['/menus/{menu}/pdf', 'post', 'Upload an immutable PDF to tenant storage; does not publish it', 'upload', null],
            ['/menus/{menu}/pdf', 'delete', 'Detach PDF from working copy, retaining any published version', 'Revision', null],
            ['/menus/{menu}/{operation}', 'post', 'Publish / withdraw (menus_publish), archive / restore (menus_write). Archiving live content also requires publishing rights.', 'Revision', null],
        ];
        foreach ($definitions as [$suffix, $method, $summary, $input, $output]) {
            $operation = ['tags' => ['Clubhouse'], 'summary' => $summary, 'security' => [['PersonalMobileSession' => []]],
                'parameters' => [['name' => 'tenant', 'in' => 'path', 'required' => true, 'schema' => $id]],
                'responses' => ['200' => ['description' => 'Successful result', 'content' => [$output === 'pdf' ? 'application/pdf' : 'application/json' => ['schema' => $output === 'pdf' ? $text + ['format' => 'binary'] : $this->object(['data' => $output ? ['$ref' => '#/components/schemas/'.$output] : ['type' => 'object']])]]],
                    '401' => ['description' => 'No valid personal mobile session'], '403' => ['description' => 'No current authorization'],
                    '404' => ['description' => 'Unknown, unpublished or foreign-tenant record'], '422' => ['description' => 'Invalid fields or stale revision'], '503' => ['description' => 'Storage unavailable']]];
            foreach (['opening', 'exception', 'menu', 'operation', 'request', 'import'] as $parameter) {
                if (str_contains($suffix, '{'.$parameter.'}')) {
                    $operation['parameters'][] = ['name' => $parameter, 'in' => 'path', 'required' => true,
                        'schema' => $parameter === 'operation' ? $text + ['enum' => str_starts_with($suffix, '/requests/')
                            ? ['claim', 'reply', 'request_information', 'confirm', 'reject', 'cancel'] : ['publish', 'withdraw', 'archive', 'restore']] : $id];
                }
            }
            if ($output === 'pdf') {
                $operation['parameters'][] = ['name' => 'draft', 'in' => 'query', 'schema' => $text + ['enum' => ['0', '1']]];
            }
            if ($suffix === '/manage') {
                $operation['parameters'][] = ['name' => 'page', 'in' => 'query', 'schema' => $id + ['maximum' => 10000, 'default' => 1]];
                $operation['parameters'][] = ['name' => 'status', 'in' => 'query', 'schema' => $text + ['enum' => ['all', 'draft', 'published', 'archived']]];
                $operation['parameters'][] = ['name' => 'search', 'in' => 'query', 'schema' => $text + ['maxLength' => 160]];
            }
            if ($input) {
                $upload = in_array($input, ['upload', 'import-upload'], true);
                $schema = $upload ? $this->object(['revision' => $revision, 'file' => $text + ['format' => 'binary', 'description' => $input === 'upload' ? 'PDF only; at most 10 MiB.' : 'PDF, DOCX, JPEG or PNG; at most 10 MiB.']], ['revision', 'file']) : ['$ref' => '#/components/schemas/'.$input];
                $operation['requestBody'] = ['required' => true, 'content' => [$upload ? 'multipart/form-data' : 'application/json' => ['schema' => $schema]]];
            }
            $operation['responses']['409'] = ['description' => 'Conflicting idempotency key or changed state'];
            if ($output === 'binary') {
                $operation['responses']['200']['content'] = ['application/octet-stream' => ['schema' => $text + ['format' => 'binary']]];
            }
            $paths[$prefix.$suffix][$method] = $operation;
        }
        foreach (['data' => 'application/json', 'menus/{menu}/pdf' => 'application/pdf'] as $suffix => $mime) {
            $parameters = [['name' => 'club', 'in' => 'path', 'required' => true, 'schema' => $text]];
            if (str_contains($suffix, '{menu}')) {
                $parameters[] = ['name' => 'menu', 'in' => 'path', 'required' => true, 'schema' => $id];
            }
            $paths['/public/clubhouse/{club}/'.$suffix]['get'] = ['tags' => ['Published website content'], 'summary' => 'Explicit public opt-in; currently valid web publications only', 'security' => [],
                'parameters' => $parameters, 'responses' => ['200' => ['description' => 'Published content', 'content' => [$mime => ['schema' => $mime === 'application/pdf' ? $text + ['format' => 'binary'] : $this->object(['data' => ['$ref' => '#/components/schemas/Overview']])]]],
                    '404' => ['description' => 'Public access disabled, foreign domain or unpublished content']]];
        }

        return ['openapi' => '3.0.3', 'info' => ['title' => 'ClubUnio Clubhouse API', 'version' => '1.0.0',
            'description' => 'Personal mobile sessions, never integration tokens. Grants do not change base roles. Plain text and strictly validated structured menu content, with DE/EN fallback. AI import requires explicit action and tenant configuration; publication remains manual. Request notifications use durable intents with fresh recipient and delivery checks. No automatic external publication.'],
            'paths' => $paths, 'components' => ['schemas' => $schemas, 'securitySchemes' => ['PersonalMobileSession' => ['type' => 'http', 'scheme' => 'bearer']]]];
    }

    private function object(array $properties, array $required = []): array
    {
        return ['type' => 'object', 'properties' => $properties] + ($required ? ['required' => $required] : []);
    }
}

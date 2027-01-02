<?php

namespace App\Support;

/** Die Beschreibung der API (resources/docs/api.php) für die Seite, für OpenAPI und für den Zwischenspeicher. */
class ApiDocs
{
    public const HOST = 'https://wolffiles.eu';

    private static ?array $data = null;

    private static function data(): array
    {
        return self::$data ??= require resource_path('docs/api.php');
    }

    /** @return array<string, array<string, array>> Bereich => [id => Endpunkt] */
    public static function sections(): array
    {
        $out = [];
        foreach (self::data()['sections'] as $section => $endpoints) {
            foreach ($endpoints as $id => $e) {
                $params = [];
                foreach ($e['params'] ?? [] as $name => $p) {
                    $in = $p['in'] ?? 'query';
                    $params[$name] = ['in' => $in, 'required' => $in === 'path' || ($p['required'] ?? false), 'text' => 'api.p.'.($p['text'] ?? rtrim($name, '[]'))] + $p;
                }
                $out[$section][$id] = ['id' => $id, 'method' => $e[0], 'path' => $e[1], 'params' => $params] + $e
                    + ['limit' => 1200, 'cache' => 0, 'auth' => null, 'errors' => [], 'try' => [], 'type' => null, 'body' => 'application/json', 'status' => 200, 'returns' => null];
            }
        }

        return $out;
    }

    /** @return array<string, array> */
    public static function endpoints(): array
    {
        return array_merge(...array_values(self::sections()));
    }

    public static function internal(): array
    {
        return self::data()['internal'];
    }

    /** Wie lange eine Antwort gespeichert werden darf; nicht beschriebene Adressen nie. */
    public static function cacheSeconds(string $path): int
    {
        foreach (self::data()['sections'] as $endpoints) {
            foreach ($endpoints as $e) {
                if ($e[0] === 'GET' && $e[1] === $path) {
                    return $e['cache'] ?? 0;
                }
            }
        }

        return 0;
    }

    /** @return array<string, int> beschriebene Parameter in der Adresse, als Schlüssel */
    public static function queryParams(string $path): array
    {
        foreach (self::data()['sections'] as $endpoints) {
            foreach ($endpoints as $e) {
                if ($e[0] === 'GET' && $e[1] === $path) {
                    return array_flip(array_keys(array_filter($e['params'] ?? [], fn ($p) => ($p['in'] ?? 'query') === 'query')));
                }
            }
        }

        return [];
    }

    /** Beispieladresse ohne Host, z. B. /api/v1/files/search?q=goldrush&limit=3 */
    public static function exampleUrl(array $endpoint): string
    {
        $path = $endpoint['path'];
        $query = [];
        foreach ($endpoint['try'] as $name => $value) {
            $in = $endpoint['params'][$name]['in'];
            if ($in === 'path') {
                $path = str_replace('{'.$name.'}', rawurlencode((string) $value), $path);
            } elseif ($in === 'query') {
                $query[$name] = $value;
            }
        }

        return $path.($query ? '?'.http_build_query($query) : '');
    }

    /** Beispiel für die Kommandozeile, gleich in der Seite, damit es auch ohne JavaScript da ist. */
    public static function curl(array $endpoint): string
    {
        $args = [];
        if ($endpoint['auth'] === 'token') {
            $args[] = '-H "Authorization: Bearer $TOKEN"';
        } elseif ($endpoint['auth'] === 'clan') {
            $args[] = '-H "X-Clan-Api-Key: $KEY"';
        }
        $body = array_filter($endpoint['try'], fn ($name) => $endpoint['params'][$name]['in'] === 'body', ARRAY_FILTER_USE_KEY);
        if ($body && $endpoint['body'] === 'application/json') {
            $args[] = '-H "Content-Type: application/json"';
            $args[] = "-d '".json_encode($body, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)."'";
        } else {
            foreach ($body as $name => $value) {
                $args[] = '-F "'.$name.'='.$value.'"';
            }
        }
        if ($endpoint['method'] === 'POST' && ! $body) {
            $args[] = '-X POST';
        }
        if ($endpoint['type'] && $endpoint['type'] !== 'text/html') {
            $args[] = '-OJ';
        }

        return 'curl "'.self::HOST.self::exampleUrl($endpoint).'"'.implode('', array_map(fn ($a) => " \\\n  ".$a, $args));
    }

    /**
     * Antwort als Zeilen für die Seite: [Tiefe, Name, Typ, Schlüssel der Erklärung]. Verweise werden aufgeklappt.
     *
     * @return list<array{0: int, 1: string, 2: string, 3: ?string}>
     */
    public static function fields(mixed $spec, int $depth = 0): array
    {
        if ($spec === null) {
            return [];
        }
        if (is_string($spec)) {
            $type = self::parse($spec);

            return $type['ref'] && $type['ref'] !== 'Objectives' ? self::fields(self::data()['schemas'][$type['ref']], $depth) : [];
        }
        if (array_is_list($spec)) {
            return self::fields($spec[0], $depth);
        }
        $rows = [];
        foreach ($spec as $name => $sub) {
            $text = is_string($sub) ? self::parse($sub)['text'] : null;
            $rows[] = [$depth, rtrim($name, '?'), self::label($sub), $text ? 'api.f.'.$text : null];
            array_push($rows, ...self::fields($sub, $depth + 1));
        }

        return $rows;
    }

    private static function label(mixed $spec): string
    {
        if (is_array($spec)) {
            return array_is_list($spec) ? self::label($spec[0]).'[]' : 'object';
        }
        $t = self::parse($spec);
        $name = $t['ref'] || $t['map'] ? 'object' : ['int' => 'integer', 'num' => 'number', 'str' => 'string', 'bool' => 'boolean', 'dec' => 'string (number)', 'date' => 'string (date-time)', 'time' => 'string (date-time)', 'any' => 'any', 'file' => 'file'][$t['type']];

        return $name.($t['null'] ? ' | null' : '');
    }

    /** "{@Objectives}?|objectives" → Typ, Verweis, freie Schlüssel, null erlaubt, Erklärung */
    private static function parse(string $spec): array
    {
        [$type, $text] = explode('|', $spec, 2) + [1 => null];
        $null = str_ends_with($type, '?');
        $type = rtrim($type, '?');
        $map = str_starts_with($type, '{');
        $type = trim($type, '{}');

        return ['type' => $type, 'ref' => $type[0] === '@' ? substr($type, 1) : null, 'map' => $map, 'null' => $null, 'text' => $text];
    }

    /** Feldtyp → JSON Schema */
    public static function schema(mixed $spec): array
    {
        if (is_array($spec)) {
            if (array_is_list($spec)) {
                return ['type' => 'array', 'items' => self::schema($spec[0])];
            }
            $out = ['type' => 'object', 'properties' => [], 'required' => []];
            foreach ($spec as $name => $sub) {
                $key = rtrim($name, '?');
                $out['properties'][$key] = self::schema($sub);
                if ($key === $name) {
                    $out['required'][] = $key;
                }
            }

            return $out['required'] ? $out : array_diff_key($out, ['required' => 1]);
        }

        $t = self::parse($spec);
        $schema = $t['ref'] ? ['$ref' => '#/components/schemas/'.$t['ref']] : [
            'int' => ['type' => 'integer'], 'num' => ['type' => 'number'], 'str' => ['type' => 'string'], 'bool' => ['type' => 'boolean'],
            'any' => ['type' => ['string', 'number', 'boolean', 'object', 'array', 'null']],
            'dec' => ['type' => 'string', 'pattern' => '^-?\d+(\.\d+)?$'], 'date' => ['type' => 'string', 'format' => 'date-time'],
            'time' => ['type' => 'string', 'examples' => ['2027-01-02 20:15:00']], 'file' => ['type' => 'string', 'format' => 'binary'],
        ][$t['type']];
        if ($t['map']) {
            $schema = ['type' => 'object', 'additionalProperties' => $schema];
        }
        if ($t['null']) {
            $schema = isset($schema['$ref']) ? ['anyOf' => [$schema, ['type' => 'null']]] : ['type' => [$schema['type'], 'null']] + $schema;
        }

        return $schema + ($t['text'] ? ['description' => self::en('api.f.'.$t['text'])] : []);
    }

    /** Übersetzter Text für die Seite, `so` Geschriebenes als Code. */
    public static function html(string $key): string
    {
        return preg_replace('/`([^`]+)`/', '<code class="text-amber-300 break-words">$1</code>', e(__($key)));
    }

    /** Was für einen Parameter gilt, als kurze Zeile: Typ, Standard, Grenzen, erlaubte Werte. */
    public static function rules(array $param): string
    {
        $out = [self::label($param['type']).(isset($param['minLength']) || isset($param['maxLength']) ? ' ('.($param['minLength'] ?? 0).'–'.($param['maxLength'] ?? '').')' : '')];
        if (isset($param['default'])) {
            $out[] = __('api.default').' '.$param['default'];
        }
        if (isset($param['max'])) {
            $out[] = ($param['min'] ?? 0).'–'.$param['max'];
        }
        if (isset($param['enum'])) {
            $out[] = implode(' | ', $param['enum']);
        }

        return implode(' · ', $out);
    }

    /** Die ganze API als OpenAPI 3.1 (Texte englisch). */
    public static function openApi(): array
    {
        $paths = [];
        foreach (self::sections() as $section => $endpoints) {
            foreach ($endpoints as $id => $e) {
                $paths[$e['path']][strtolower($e['method'])] = self::operation($section, $id, $e);
            }
        }

        return [
            'openapi' => '3.1.0',
            'info' => ['title' => 'Wolffiles API', 'version' => 'v1', 'description' => self::en('api.intro').' '.self::en('api.limits_text'), 'contact' => ['url' => self::HOST.'/contact']],
            'servers' => [['url' => self::HOST]],
            'externalDocs' => ['url' => self::HOST.'/api-docs'],
            'tags' => array_map(fn ($s) => ['name' => $s, 'description' => self::en('api.s.'.$s)], array_keys(self::sections())),
            'paths' => $paths,
            'components' => [
                'schemas' => array_map(self::schema(...), self::data()['schemas']),
                'securitySchemes' => [
                    'token' => ['type' => 'http', 'scheme' => 'bearer', 'description' => self::en('api.auth_token')],
                    'clan' => ['type' => 'apiKey', 'in' => 'header', 'name' => 'X-Clan-Api-Key', 'description' => self::en('api.auth_clan')],
                ],
            ],
        ];
    }

    private static function operation(string $section, string $id, array $e): array
    {
        $op = ['operationId' => $id, 'tags' => [$section], 'summary' => self::en("api.e.{$id}.t"), 'description' => self::en("api.e.{$id}.d")];
        $body = ['type' => 'object', 'properties' => [], 'required' => []];
        foreach ($e['params'] as $name => $p) {
            $schema = self::paramSchema($p);
            if ($p['in'] === 'body') {
                $body['properties'][$name] = ['description' => self::en($p['text'])] + (str_ends_with($name, '[]') ? ['type' => 'array', 'items' => $schema] : $schema);
                if ($p['required']) {
                    $body['required'][] = $name;
                }
            } else {
                $op['parameters'][] = ['name' => $name, 'in' => $p['in'], 'required' => $p['required'], 'description' => self::en($p['text']), 'schema' => $schema]
                    + (isset($e['try'][$name]) ? ['example' => $e['try'][$name]] : []);
            }
        }
        if ($body['properties']) {
            $op['requestBody'] = ['required' => true, 'content' => [$e['body'] => ['schema' => $body]]];
        }

        $ok = ['description' => 'OK'];
        if ($e['cache'] > 0) {
            $ok['headers'] = [
                'Cache-Control' => ['schema' => ['type' => 'string', 'const' => 'public, max-age='.$e['cache']]],
                'Age' => ['description' => self::en('api.age'), 'schema' => ['type' => 'integer', 'maximum' => $e['cache']]],
                'ETag' => ['schema' => ['type' => 'string']],
            ];
        }
        $ok['content'] = $e['type'] ? [$e['type'] => ['schema' => ['type' => 'string']]] : ['application/json' => ['schema' => self::schema($e['returns'])]];
        $op['responses'] = [(string) $e['status'] => $ok];
        foreach (self::errors($e) as $status) {
            $op['responses'][(string) $status] = ['description' => self::en('api.err.'.$status), 'content' => ['application/json' => ['schema' => ['$ref' => '#/components/schemas/Error']]]]
                + ($status === 429 ? ['headers' => ['Retry-After' => ['schema' => ['type' => 'integer']]]] : []);
        }
        if ($e['auth']) {
            $op['security'] = [[$e['auth'] => []]];
        }
        if ($e['limit']) {
            $op['x-rate-limit-per-minute'] = $e['limit'];
        }

        return $op;
    }

    /** Fehler dieser Adresse; 422 gibt es bei allen mit Parametern, 429 überall, wo es ein Limit gibt. */
    public static function errors(array $endpoint): array
    {
        $errors = [...$endpoint['errors'], ...($endpoint['limit'] ? [429] : [])];
        if (str_starts_with($endpoint['path'], '/api/') && in_array('query', array_column($endpoint['params'], 'in')) && ! $endpoint['auth']) {
            $errors[] = 422;
        }
        sort($errors);

        return array_values(array_unique($errors));
    }

    private static function paramSchema(array $p): array
    {
        $schema = self::schema($p['type']);
        foreach (['enum' => 'enum', 'default' => 'default', 'min' => 'minimum', 'max' => 'maximum', 'minLength' => 'minLength', 'maxLength' => 'maxLength'] as $from => $to) {
            if (isset($p[$from])) {
                $schema[$to] = $p[$from];
            }
        }

        return $schema;
    }

    private static function en(string $key): string
    {
        return (string) __($key, [], 'en');
    }
}

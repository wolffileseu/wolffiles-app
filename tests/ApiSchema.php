<?php

namespace Tests;

use App\Support\ApiDocs;

/** Vergleicht eine Antwort der API mit ihrer Beschreibung. */
class ApiSchema
{
    /** @return list<string> Abweichungen, leer = alles wie beschrieben */
    public static function check(mixed $value, array $schema, string $at = '$'): array
    {
        if (isset($schema['$ref'])) {
            $schemas = (require resource_path('docs/api.php'))['schemas'];

            return self::check($value, ApiDocs::schema($schemas[basename($schema['$ref'])]), $at);
        }
        if (isset($schema['anyOf'])) {
            return $value === null ? [] : self::check($value, $schema['anyOf'][0], $at);
        }
        $types = (array) ($schema['type'] ?? []);
        $is = match (true) {
            $value === null => 'null',
            is_bool($value) => 'boolean',
            is_int($value) => 'integer',
            is_float($value) => 'number',
            is_string($value) => 'string',
            $value === [] => in_array('object', $types) ? 'object' : 'array', // leeres PHP-Array: beides möglich
            default => array_is_list($value) ? 'array' : 'object',
        };
        if (! in_array($is, $types) && ! ($is === 'integer' && in_array('number', $types))) {
            return ["$at: $is statt ".implode('|', $types)];
        }
        $errors = [];
        if (isset($schema['pattern']) && is_string($value) && ! preg_match('/'.$schema['pattern'].'/', $value)) {
            $errors[] = "$at: \"$value\" passt nicht";
        }
        if ($is === 'array' && isset($schema['items'])) {
            foreach ($value as $i => $item) {
                array_push($errors, ...self::check($item, $schema['items'], $at.'['.$i.']'));
            }
        }
        if ($is === 'object' && isset($schema['properties']) && $value !== []) {
            foreach (array_diff($schema['required'] ?? [], array_keys($value)) as $name) {
                $errors[] = "$at.$name fehlt";
            }
            foreach ($value as $name => $item) {
                array_push($errors, ...(isset($schema['properties'][$name]) ? self::check($item, $schema['properties'][$name], "$at.$name") : ["$at.$name ist nicht beschrieben"]));
            }
        } elseif ($is === 'object' && isset($schema['additionalProperties'])) {
            foreach ($value as $name => $item) {
                array_push($errors, ...self::check($item, $schema['additionalProperties'], "$at.$name"));
            }
        }

        return $errors;
    }
}

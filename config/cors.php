<?php

// Nur was vom Standard des Frameworks abweicht: diese Header dürfen Webseiten mit fetch() lesen.
return [
    'exposed_headers' => ['Age', 'ETag', 'Retry-After', 'X-RateLimit-Limit', 'X-RateLimit-Remaining'],
];

<?php

declare(strict_types=1);

return [
    'enabled' => true,
    'url' => 'https://nooreddinemaiza.github.io/nm-framework-installable-services/',
    'trusted_keys' => [
        'hello-release-2026' => <<<'PEM'
-----BEGIN PUBLIC KEY-----
MIIBojANBgkqhkiG9w0BAQEFAAOCAY8AMIIBigKCAYEA1brhSZGLq4CtPBUCPALa
z8oVgF9BGCsp7Y5d1+SZQZ/WS200O3vJl6Pp6y/74MN1Qp+TODwyzUaflc9yt3zA
Z5+kr91x726rer01wjFnnkYqfKmp/NlVWoGEj9hxPyXeth0bV5JPdki689UHJxIc
Yl/qgIsXUaq7PADqjziLceFSChFsCecpnF3Hr+29gQ223NDjf/K2Y9Kor5D3k4VT
+PwAuZnDt/ErQucJjejgV4Ea+o9JeJHLwSlhfX3eYHtN16Jvdp1JPk1PIBbRiYYy
Ry8FopBEIqgkozxcwO2u6ZTz8BtSQWw3mRj7ylK8bSQZRiwcO0Z0L1GwjvmhpHZO
WibEmB0kvo1PgPvy+YsVEhzqCXO7Rjny713tqwJLmY0cxjZXXyTY57Rh3mILf3Qs
grtoZLJn87a42JXLTkoNnxNb4GOKnF8vEKO8pH4Keu65EKcukcJj2+/GK7/HgLPb
+pzzGk5dyak1XtARK/jiEWAoqdtp4ZshmyN8uVOLfJZBAgMBAAE=
-----END PUBLIC KEY-----
PEM,
    ],
    'revoked_key_ids' => [],
    'revoked_package_hashes' => [],
    'cache' => ['path' => 'storage/cache/service-registry'],
    'http' => ['timeout' => 10, 'maxbytes' => 1048576],
];

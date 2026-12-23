<?php

declare(strict_types=1);

use Isolated\Symfony\Component\Finder\Finder;

// Every vendored package moves under the plugin's own namespace, so another plugin's copy of
// Guzzle, PSR or the SDK can never be the one this plugin loads. Composer's runtime classes stay
// global: the SDK reads its own version from Composer\InstalledVersions for its User-Agent.
return [
    'prefix' => 'InternetData\\WordPress\\Vendor',
    'finders' => [
        Finder::create()->files()->in('vendor')->exclude(['composer', 'bin'])
            ->name(['*.php', 'composer.json', 'LICENSE']),
        Finder::create()->append(['vendor/composer/installed.json']),
    ],
    'exclude-namespaces' => ['Composer'],
    // PHP-Scoper prefixes a class named in a string only where the name is all the string holds. The SDK reads
    // an answer by types such as '\InternetData\Internal\Model\WebDetail[]' and 'array<string,...>', which it
    // leaves naming classes that aren't there. So any name still without the prefix gets it here, in a comment
    // too, and build.sh refuses a build that holds one.
    'patchers' => [
        static function (string $path, string $prefix, string $code): string {
            if (!str_ends_with($path, '.php')) {
                return $code;
            }
            $unprefixed = '/(?<![\w\\\\])\\\\*\K(?!InternetData\\\\+WordPress\\\\)(?=(GuzzleHttp|Psr|InternetData)\\\\[A-Z\\\\])/';
            return preg_replace($unprefixed, $prefix . '\\', $code);
        },
    ],
];

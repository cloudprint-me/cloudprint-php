<?php

declare(strict_types=1);

$root = dirname(__DIR__);
$files = [$root . '/README.md', ...glob($root . '/docs/*.md')];
$package = json_decode(file_get_contents($root . '/composer.json'), true, flags: JSON_THROW_ON_ERROR);

// Isolate imports when compiling the snippets together with a single php -l.
$source = "<?php\nnamespace { exit(1); }\n";
$number = 0;
foreach ($files as $file) {
    $markdown = file_get_contents($file);
    if (
        $file === $root . '/README.md'
        && !in_array('composer require ' . $package['name'], preg_split('/\R/', $markdown), true)
    ) {
        throw new RuntimeException('The README install command must match composer.json.');
    }
    // The distributed README must also work without the source-only examples and guides.
    if (preg_match('~\]\((?:\./)?(?:examples|docs)/~', $markdown)) {
        throw new RuntimeException('Use a public link to examples and guides in ' . basename($file));
    }
    preg_match_all(
        '~\]\(https://github.com/cloudprint-me/cloudprint-php/(?:blob|tree)/main/([^#)]+)~',
        $markdown,
        $links,
    );
    foreach ($links[1] as $path) {
        if (!file_exists($root . '/' . $path)) {
            throw new RuntimeException("Missing link target: $path");
        }
    }

    if (!preg_match_all('/^```php\R(.*?)^```/ms', $markdown, $blocks)) {
        throw new RuntimeException('No PHP examples found in ' . basename($file));
    }

    foreach ($blocks[1] as $index => $code) {
        $snippet = str_starts_with($code, '<?php') ? substr($code, 5) : $code;
        try {
            PhpToken::tokenize("<?php\n" . $snippet, TOKEN_PARSE);
        } catch (ParseError $error) {
            $location = basename($file) . ' example ' . ($index + 1);
            throw new RuntimeException("Invalid PHP in $location.", 0, $error);
        }
        ++$number;
        $source .= "namespace Example$number {\n$snippet\n}\n";
    }
}

$build = $root . '/build';
if (!is_dir($build) && !mkdir($build, 0700)) {
    throw new RuntimeException('Cannot create build directory.');
}
if (file_put_contents($build . '/readme.php', $source) !== strlen($source)) {
    throw new RuntimeException('Cannot write documentation examples.');
}

<?php
declare(strict_types=1);

use Sfi\Sfi\Service\HomepageWarmer;

require __DIR__ . '/../../Packages/Sites/Sfi.Sfi/Classes/Sfi/Sfi/Service/HomepageWarmer.php';

$html = <<<'HTML'
<a href="/story.html?utm_source=home#section">Story</a>
<header>
    <a href="/study.html#menu">Study</a>
    <a href="https://sfi.ru/about.html">About</a>
    <a href="/sveden/common">Disclosure</a>
    <a href="//www.sfi.ru/en">English</a>
</header>
<a href="http://sfi.ru/study.html">Mobile copy</a>
<a href="story.html">Story again</a>
<a href="/external.html">Offsite shortcut</a>
<a href="/">Home</a><a href="#menu">Menu</a>
<a href="https://sfi.ru.example.org/other.html">Other site</a>
<a href="//sfi.ru:8080/a.html">Other port</a>
<a href="mailto:contact@sfi.ru">Email</a>
<a href="/neos/preview?node=secret">Preview</a>
<a href="/news.html@user-test">Workspace</a>
<a href="/docs/file.pdf">Download</a>
<a href="/../neos">Traversal</a>
HTML;
$visited = [];
HomepageWarmer::run(static function ($path) use ($html, &$visited) {
    $visited[] = $path;
    return match ($path) {
        '/' => [200, $html, ''],
        '/sveden/common' => [301, '', 'https://sfi.ru/about/sveden/common.html'],
        '/external.html' => [302, '', 'https://example.org/other.html'],
        '/about/sveden/common.html' => [200, '<a href="/about/sveden/outside.html">Other</a>
            <ul id="SubSectionMenu">
                <li><a href="/about/sveden/common.html#SubSectionMenu">Current</a></li>
                <li><a href="/about/sveden/inter.html#SubSectionMenu">International</a></li>
                <li><a href="/about/sveden/inter.html">Duplicate</a></li>
                <li><a href="/sveden/education">Education</a></li>
                <li><a href="/other.html">Outside section</a></li>
                <li><a href="https://example.org/about/sveden/doc.html">External</a></li>
            </ul>', ''],
        '/sveden/education' => [301, '', '/sveden/education.html'],
        '/sveden/education.html' => [302, '', '/second-hop.html'],
        default => [200, '<a href="/deeper.html">No recursion</a>', ''],
    };
});
if ($visited !== ['/', '/study.html', '/about.html', '/sveden/common', '/en',
    '/story.html', '/external.html', '/about/sveden/common.html',
    '/about/sveden/inter.html', '/sveden/education', '/sveden/education.html']) {
    throw new RuntimeException('Unexpected requests: ' . json_encode($visited));
}

$attempts = 0;
try {
    HomepageWarmer::run(static function ($path) use ($html, &$attempts) {
        if ($path === '/') {
            return [200, $html, ''];
        }
        ++$attempts;
        return [503, '', ''];
    });
    throw new LogicException('Expected to stop when the site is unavailable');
} catch (RuntimeException $error) {
    if ($attempts !== 3) {
        throw $error;
    }
}

$visited = [];
HomepageWarmer::run(static function ($path) use ($html, &$visited) {
    $visited[] = $path;
    return [200, $html, ''];
}, homepageOnly: true);
if ($visited !== ['/']) {
    throw new RuntimeException('News publishing should only warm the homepage');
}

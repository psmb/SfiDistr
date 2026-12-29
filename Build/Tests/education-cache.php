<?php
declare(strict_types=1);

require __DIR__ . '/../EducationSnapshot.php';

function check(bool $ok): void {
    if (!$ok) {
        throw new RuntimeException('Check failed at line ' . debug_backtrace()[0]['line']);
    }
}

$dir = sys_get_temp_dir() . '/education-' . bin2hex(random_bytes(6));
mkdir("$dir/Data/Persistent", 0755, true);
mkdir("$dir/Web/sveden", 0755, true);
$target = "$dir/Web/sveden/education.html";
$pending = "$dir/Data/Persistent/education.pending";
$html = <<<'HTML'
<html><body><main><table><tr><td itemprop="educationPlan">Plan</td><td itemprop="educationRpd">
<a href="/document.pdf" data-signature='{"signee":"Test","signeePosition":"Rector","signDate":"2026","signKey":"n:test"}'>PDF</a>
</td></tr></table></main></body></html>
HTML;

try {
    $job = new EducationSnapshot($dir);
    $job->refresh(fn() => [200, $html]);
    check(file_get_contents($target) === $html);
    foreach ([[302,$html], [500,$html], [200,'<html>login</html>'], [200,substr($html,0,-12)],
              [200,str_replace('signKey', 'missing', $html)], [200,str_replace('Plan</td>', 'neos-error</td>', $html)]] as $bad) {
        touch($pending);
        try {
            $job->refresh(fn() => $bad);
            throw new LogicException('Bad snapshot accepted');
        } catch (RuntimeException $exception) {
            check(file_get_contents($target) === $html && file_exists($pending));
        }
    }
    unlink($target);
    $job->refresh(function () use ($pending, $target, $html, $job) {
        check(file_get_contents($target) === $html);
        $job->refresh(fn() => throw new LogicException('Overlapping worker ran'));
        touch($pending);
        return [200, str_replace('PDF','old rendering',$html)];
    });
    check(file_exists($pending));
    check(file_get_contents($target) === $html);
    $new = str_replace('PDF','New PDF',$html);
    $job->refresh(fn() => [200, $new]);
    check(!file_exists($pending) && file_get_contents($target) === $new);
    echo "Education snapshot checks passed\n";
} finally {
    foreach (glob("$dir/Data/Persistent/*") as $file) {
        unlink($file);
    }
    if (is_link($target) || is_file($target)) {
        unlink($target);
    }
    foreach (['/Web/sveden','/Web','/Data/Persistent','/Data',''] as $suffix) {
        rmdir($dir . $suffix);
    }
}

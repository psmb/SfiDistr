<?php
declare(strict_types=1);

/** Run outside Flow so even a failed bootstrap cannot overwrite the last good page. */
final class EducationSnapshot
{
    public function __construct(private string $root)
    {
    }

    public function refresh(callable $fetch): void
    {
        $state = $this->root . '/Data/Persistent/education';
        $target = $this->root . '/Web/sveden/education.html';
        $lock = fopen("$state.lock", 'c');
        if (!$lock) {
            throw new RuntimeException('Cannot open education refresh lock');
        }
        if (!flock($lock, LOCK_EX | LOCK_NB)) {
            return;
        }
        try {
            // Restore the public link after container replacement before contacting Flow.
            if (is_file("$state.html")) {
                $this->link($target, "$state.html");
            }
            // Claim this batch before rendering. New publishes create a fresh marker.
            if (is_file("$state.pending") && !rename("$state.pending", "$state.running")) {
                throw new RuntimeException('Cannot claim refresh');
            }
            [$status, $html] = $fetch();
            if ($status !== 200 || !is_string($html)) {
                throw new RuntimeException("Education request returned HTTP $status");
            }
            $this->validate($html);
            clearstatcache();
            if (is_file("$state.pending")) {
                return;
            }
            if (file_put_contents("$state.next", $html) !== strlen($html)
                || !chmod("$state.next", 0644) || !rename("$state.next", "$state.html")) {
                throw new RuntimeException('Cannot replace education snapshot');
            }
            $this->link($target, "$state.html");
            if (is_file("$state.running")) {
                unlink("$state.running");
            }
        } catch (Throwable $failure) {
            touch("$state.pending");
            throw $failure;
        } finally {
            if (is_file("$state.next")) {
                unlink("$state.next");
            }
            fclose($lock);
        }
    }

    private function link(string $target, string $snapshot): void
    {
        if (is_link($target) && readlink($target) === $snapshot) {
            return;
        }
        if (!is_dir(dirname($target)) && !mkdir(dirname($target), 0755, true)) {
            throw new RuntimeException('Cannot create public directory');
        }
        $temp = dirname($target) . '/.education.next';
        if (is_link($temp)) {
            unlink($temp);
        }
        if (!symlink($snapshot, $temp) || !rename($temp, $target)) {
            throw new RuntimeException('Cannot install public education link');
        }
    }

    private function validate(string $html): void
    {
        if (!str_ends_with(trim($html), '</html>') || !str_contains($html, '</main>')
            || preg_match('/neos-error|neos-fusion-exception|Exception #|data-__neos-|@user-|__trustedProperties/i', $html)) {
            throw new RuntimeException('Incomplete, failed or non-public education response');
        }
        $dom = new DOMDocument();
        if (!$dom->loadHTML($html, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING)) {
            throw new RuntimeException('Invalid education HTML');
        }
        $xpath = new DOMXPath($dom);
        $plans = $xpath->query('//main//table//*[@itemprop="educationPlan"]');
        $courses = $xpath->query('//main//table//*[@itemprop="educationRpd"]');
        $links = $xpath->query('//main//a[@data-signature]');
        if (!$plans->length || $plans->length !== $courses->length || !$links->length) {
            throw new RuntimeException('Missing education rows or signed links');
        }
        foreach ($links as $link) {
            $data = json_decode($link->getAttribute('data-signature'), true);
            if (!$link->getAttribute('href') || empty($data['signKey']) || empty($data['signDate'])
                || empty($data['signee']) || empty($data['signeePosition'])) {
                throw new RuntimeException('Incomplete signed document link');
            }
        }
    }
}

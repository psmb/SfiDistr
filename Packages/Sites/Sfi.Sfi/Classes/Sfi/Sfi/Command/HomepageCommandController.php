<?php
declare(strict_types=1);

namespace Sfi\Sfi\Command;

use Neos\Flow\Annotations as Flow;
use Neos\Flow\Cache\CacheManager;
use Neos\Flow\Cli\CommandController;
use Neos\Flow\Core\Bootstrap;
use Neos\Flow\SignalSlot\Dispatcher;
use Sfi\Sfi\Service\HomepageWarmer;
use Sfi\Sfi\Service\ScheduledVisibility;

/** @Flow\Scope("singleton") */
class HomepageCommandController extends CommandController
{
    /** @Flow\Inject */
    protected CacheManager $cacheManager;

    /** @Flow\Inject */
    protected ScheduledVisibility $visibility;

    /** @Flow\Inject */
    protected Dispatcher $dispatcher;

    /**
     * Warm homepage links once per deployment or full content cache clear.
     *
     * @param string $revision Deployed Git commit
     */
    public function warmCommand(string $revision): void
    {
        $cache = $this->cacheManager->getCache('Neos_Fusion_Content');
        // A slow crawl or an education refresh can span multiple cron ticks.
        // On a fresh content cache, also cover changes during the first minute.
        $cursor = 'Sfi_VisibilityCheckedUntil';
        $now = new \DateTimeImmutable();
        $since = $cache->get($cursor) ?: $now->modify('-1 minute')->format('Y-m-d H:i:s');
        $changed = $this->visibility->registerChanges(new \DateTimeImmutable($since), $now);
        $checkpoint = static function () use ($cache, $cursor, $now): void {
            $cache->set($cursor, $now->format('Y-m-d H:i:s'), [], 0);
        };
        if ($changed) {
            // Neos flushes at shutdown. Advance only after that succeeds so a
            // failed flush is retried. Warm the new content on the next tick.
            $this->dispatcher->connect(Bootstrap::class, 'bootstrapShuttingDown', $checkpoint);
            $this->outputLine('Scheduled visibility changes: %d', [$changed]);
            return;
        }

        $checkpoint();

        // Untagged so ordinary publishing does not trigger a site-wide pass.
        $key = 'Sfi_HomepageWarmRevision';
        // The cron lock serializes consumers. Consume before fetching so a
        // publication during the request queues another pass.
        $pending = FLOW_PATH_DATA . 'Persistent/homepage.pending';
        $newsPublished = is_file($pending) && unlink($pending);
        if ($cache->get($key) === $revision) {
            if ($newsPublished) {
                $this->outputLine(HomepageWarmer::run(homepageOnly: true));
            }
            return;
        }

        // A failed pass can retry after a cooldown. A clear during a run must
        // leave the marker missing so the next cron invocation starts again.
        $cache->set($key, $revision, [], 3600);
        $summary = HomepageWarmer::run();
        if ($cache->get($key) === $revision) {
            $cache->set($key, $revision, [], 0);
        }
        $this->outputLine($summary);
    }
}

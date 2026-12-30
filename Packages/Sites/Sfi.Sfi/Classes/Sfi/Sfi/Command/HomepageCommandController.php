<?php
declare(strict_types=1);

namespace Sfi\Sfi\Command;

use Neos\Flow\Annotations as Flow;
use Neos\Flow\Cache\CacheManager;
use Neos\Flow\Cli\CommandController;
use Sfi\Sfi\Service\HomepageWarmer;

/** @Flow\Scope("singleton") */
class HomepageCommandController extends CommandController
{
    /** @Flow\Inject */
    protected CacheManager $cacheManager;

    /**
     * Warm homepage links once per deployment or full content cache clear.
     *
     * @param string $revision Deployed Git commit
     */
    public function warmCommand(string $revision): void
    {
        $cache = $this->cacheManager->getCache('Neos_Fusion_Content');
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

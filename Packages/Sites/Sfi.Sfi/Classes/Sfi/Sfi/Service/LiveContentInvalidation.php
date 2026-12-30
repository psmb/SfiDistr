<?php
declare(strict_types=1);

namespace Sfi\Sfi\Service;

use Neos\ContentRepository\Domain\Model\NodeInterface;
use Neos\ContentRepository\Domain\Model\Workspace;
use Neos\ContentRepository\Domain\Repository\NodeDataRepository;
use Neos\Flow\Annotations as Flow;
use Neos\Fusion\Core\Cache\ContentCache;
use Neos\Neos\Fusion\Cache\ContentCacheFlusher;

/**
 * Supplement native node tags for additions to menus and changes in news membership.
 * Collect before Neos replaces live records, then flush once at shutdown.
 * @Flow\Scope("singleton")
 */
class LiveContentInvalidation
{
    /** @Flow\Inject */
    protected ContentCache $contentCache;

    /** @Flow\Inject */
    protected NodeDataRepository $nodeDataRepository;

    /** @Flow\Inject */
    protected ContentCacheFlusher $flusher;

    private array $tags = [];
    private bool $warmHomepage = false;

    public static function childrenTag(string $path): string
    {
        // Fusion adds this suffix to the dynamic tags recorded by MenuItems.
        return 'SfiChildrenDynamicTag_' . md5($path);
    }

    public function register(NodeInterface $node, ?Workspace $target = null): void
    {
        if (($target ?? $node->getWorkspace())->getName() !== 'live') {
            return;
        }
        try {
            // Repository-level publishes can bypass the Neos UI's nodePublished
            // signal. Capture the old ancestry before the live record disappears.
            if ($target !== null && $node->isRemoved()) {
                $this->flusher->registerNodeChange($node, $target);
            }
            if ($node->getNodeType()->isOfType('Neos.Neos:Document')) {
                $this->tags[self::childrenTag($node->getParentPath())] = true;
            }
            if ($node->getNodeType()->isOfType('Sfi.News:AbstractNews')) {
                $this->warmHomepage = true;
                if ($target === null) {
                    // Direct live writes have no pre-publish record to compare.
                    $this->tags['SfiLiveNews'] = true;
                    return;
                }
                $this->registerNewsTags($node->getNodeData()->getProperty('tags'));
                // Include all live variants. A tag removed from the article can shift
                // pagination even on pages that never displayed that article.
                foreach ($this->nodeDataRepository->findByIdentifierWithoutReduce($node->getIdentifier(), $target) as $previous) {
                    $this->registerNewsTags($previous->getProperty('tags'));
                }
            }
        } catch (\Throwable $error) {
            // An unresolvable node must not block editing or leave a stale list.
            $this->tags['SfiLiveCollections'] = true;
            $this->tags['SfiLiveNews'] = true;
            error_log('Falling back to broad collection invalidation: ' . $error->getMessage());
        }
    }

    private function registerNewsTags(?array $identifiers): void
    {
        foreach ($identifiers ?? [] as $identifier) {
            $this->tags['SfiNewsTag_' . $identifier] = true;
        }
    }

    public function shutdownObject(): void
    {
        if ($this->tags) {
            $this->contentCache->flushByTags(array_keys($this->tags));
            $this->tags = [];
        }
        if ($this->warmHomepage) {
            $this->warmHomepage = false;
            $this->queueHomepage();
        }
    }

    protected function queueHomepage(): void
    {
        if (!@touch(FLOW_PATH_DATA . 'Persistent/homepage.pending')) {
            error_log('Unable to queue homepage warmup');
        }
    }
}

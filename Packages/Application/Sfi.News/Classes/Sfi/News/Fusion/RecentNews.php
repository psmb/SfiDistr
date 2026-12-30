<?php
declare(strict_types=1);

namespace Sfi\News\Fusion;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\ORM\EntityManagerInterface;
use Neos\ContentRepository\Domain\Model\NodeInterface;
use Neos\ContentRepository\Domain\Service\NodeTypeManager;
use Neos\ContentRepository\Utility;
use Neos\Flow\Annotations as Flow;
use Neos\Fusion\FusionObjects\AbstractFusionObject;
use Neos\Neos\Domain\Service\ContentContext;

/** Rank lightweight candidates, then let Neos resolve only the visible stories. */
class RecentNews extends AbstractFusionObject
{
    /** @Flow\Inject */
    protected EntityManagerInterface $entityManager;

    /** @Flow\Inject */
    protected NodeTypeManager $nodeTypeManager;

    public function evaluate(): array
    {
        $root = $this->fusionValue('root');
        if (!$root instanceof NodeInterface) {
            return [];
        }

        $context = $root->getContext();
        $dimensions = $context->getDimensions();
        if (!$context instanceof ContentContext || $context->getWorkspaceName() !== 'live'
            || $context->isInBackend() || $context->isInvisibleContentShown()
            || $context->isRemovedContentShown() || $context->isInaccessibleContentShown()
            || array_keys($dimensions) !== ['language'] || count($dimensions['language']) !== 1) {
            return $this->fusionValue('fallback');
        }

        $limit = (int)$this->fusionValue('limit');
        if ($limit < 1) {
            return [];
        }
        $prefix = $root->getPath() . '/';
        $identifiers = $this->rankCandidates($prefix, $dimensions);
        if ($identifiers === null) {
            return $this->fusionValue('fallback');
        }

        $news = [];
        foreach ($identifiers as $identifier) {
            $node = $context->getNodeByIdentifier($identifier);
            if (!$node || !str_starts_with($node->getPath(), $prefix)
                || !$node->getNodeType()->isOfType('Sfi.News:AbstractNews')) {
                continue;
            }
            // Resolve the entire path in this context, including restricted or hidden parents.
            $ancestor = $node;
            while ($ancestor && $ancestor->getPath() !== $root->getPath()) {
                $ancestor = $ancestor->getParent();
            }
            if ($ancestor) {
                $news[] = $node;
                if (count($news) >= $limit) {
                    break;
                }
            }
        }
        return $news;
    }

    /** @return list<string>|null Null delegates to the original FlowQuery. */
    private function rankCandidates(string $prefix, array $dimensions): ?array
    {
        $types = array_keys($this->nodeTypeManager->getSubNodeTypes('Sfi.News:AbstractNews', false));
        $hash = Utility::sortDimensionValueArrayAndReturnDimensionsHash($dimensions);

        // Listable's stable date sort starts with the repository's index/identifier order.
        // Comparing the stored date strings directly would mix local times in different zones.
        $dates = $this->entityManager->getConnection()->fetchAllKeyValue(
            "SELECT identifier, JSON_EXTRACT(properties, '$.date')
             FROM neos_contentrepository_domain_model_nodedata
             WHERE workspace = 'live' AND removed = 0 AND hidden = 0
               AND dimensionshash = ? AND nodetype IN (?) AND path LIKE ? ESCAPE '!'
             ORDER BY sortingindex, identifier",
            [$hash, $types, strtr($prefix, ['!' => '!!', '%' => '!%', '_' => '!_']) . '%'],
            [1 => ArrayParameterType::STRING]
        );
        foreach ($dates as $identifier => $json) {
            $date = json_decode($json ?? 'null', true);
            if ($date === null) {
                $dates[$identifier] = null;
                continue;
            }
            if (!is_string($date['date'] ?? null) || !is_string($date['timezone'] ?? null)) {
                return null;
            }
            try {
                $time = new \DateTimeImmutable($date['date'], new \DateTimeZone($date['timezone']));
            } catch (\Exception) {
                // Leave nonstandard date representations to Neos' property mapper.
                return null;
            }
            $dates[$identifier] = $time->getTimestamp();
        }
        arsort($dates, SORT_REGULAR);
        return array_keys($dates);
    }
}

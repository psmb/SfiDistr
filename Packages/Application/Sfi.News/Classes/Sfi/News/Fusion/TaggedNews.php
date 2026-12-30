<?php
declare(strict_types=1);

namespace Sfi\News\Fusion;

use Neos\ContentRepository\Domain\Factory\NodeFactory;
use Neos\ContentRepository\Domain\Model\NodeInterface;
use Neos\ContentRepository\Domain\Repository\NodeDataRepository;
use Neos\Eel\FlowQuery\FlowQuery;
use Neos\Flow\Annotations as Flow;
use Neos\Fusion\FusionObjects\AbstractFusionObject;
use Neos\Neos\Domain\Service\ContentContext;

class TaggedNews extends AbstractFusionObject
{
    /** @Flow\Inject */
    protected NodeDataRepository $nodeDataRepository;

    /** @Flow\Inject */
    protected NodeFactory $nodeFactory;

    public function evaluate(): array
    {
        $site = $this->fusionValue('site');
        $tag = $this->fusionValue('tag');
        if (!$site instanceof NodeInterface || !$tag instanceof NodeInterface) {
            return [];
        }

        // Searching before variant resolution can resurrect a reference removed in a draft or translation.
        $context = $site->getContext();
        $dimensions = $context->getDimensions();
        if (!$context instanceof ContentContext || $context->getWorkspaceName() !== 'live'
            || $context->isInBackend() || $context->isInvisibleContentShown()
            || $context->isRemovedContentShown() || $context->isInaccessibleContentShown()
            || array_keys($dimensions) !== ['language'] || count($dimensions['language']) !== 1) {
            $candidates = $this->fusionValue('fallback');
        } else {
            $records = $this->nodeDataRepository->findByProperties(
                $tag->getIdentifier(), 'Sfi.News:AbstractNews', $context->getWorkspace(), $dimensions, $site->getPath()
            );
            $candidates = [];
            foreach ($records as $record) {
                $node = $this->nodeFactory->createFromNodeData($record, $context);
                if ($node !== null) {
                    $candidates[] = $node;
                }
            }
            // Preserve find() order for stories tied in Listable's stable date sort.
            usort($candidates, static fn(NodeInterface $a, NodeInterface $b) =>
                ($a->getIndex() <=> $b->getIndex()) ?: strcmp($a->getIdentifier(), $b->getIdentifier())
            );
        }

        // The identifier can also occur in body text or unrelated reference properties.
        return (new FlowQuery($candidates))->filterByReference('tags', $tag)->get();
    }
}

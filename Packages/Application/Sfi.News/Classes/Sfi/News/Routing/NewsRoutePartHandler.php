<?php
declare(strict_types=1);

namespace Sfi\News\Routing;

use Doctrine\ORM\EntityManagerInterface;
use Neos\ContentRepository\Domain\Model\NodeInterface;
use Neos\ContentRepository\Utility;
use Neos\Flow\Annotations as Flow;
use Neos\Neos\Domain\Service\ContentContext;
use Neos\Neos\Routing\FrontendNodeRoutePartHandler;

/** Inbound shortcut only. A failed match leaves all standard Neos routes available. */
class NewsRoutePartHandler extends FrontendNodeRoutePartHandler
{
    /** @Flow\Inject */
    protected EntityManagerInterface $entityManager;

    protected function resolveValue($node)
    {
        return false;
    }

    protected function matchValue($slug)
    {
        if (!preg_match('/^[a-z0-9-]+$/D', $slug)) {
            return false;
        }
        return parent::matchValue('sfi-today/news/' . $slug);
    }

    protected function getRelativeNodePathByUriPathSegmentProperties(NodeInterface $siteNode, $relativeRequestPath)
    {
        $context = $siteNode->getContext();
        $dimensions = $context->getDimensions();
        if (!$context instanceof ContentContext || $context->getWorkspaceName() !== 'live'
            || $context->isInBackend() || $context->isInvisibleContentShown()
            || $context->isRemovedContentShown() || $context->isInaccessibleContentShown()
            || $dimensions !== ['language' => ['ru']]) {
            return false;
        }

        // Resolve the small parent levels normally. Only avoid hydrating every article.
        $parent = parent::getRelativeNodePathByUriPathSegmentProperties($siteNode, dirname($relativeRequestPath));
        if ($parent === false) {
            return false;
        }
        $parentPath = $siteNode->getPath() . '/' . $parent;
        $slug = basename($relativeRequestPath);
        $paths = $this->entityManager->getConnection()->fetchFirstColumn(
            "SELECT path FROM neos_contentrepository_domain_model_nodedata
             WHERE parentpathhash = ? AND workspace = 'live' AND dimensionshash = ? AND removed = 0
               AND JSON_UNQUOTE(JSON_EXTRACT(properties, '$.uriPathSegment')) = ? LIMIT 2",
            [md5($parentPath), Utility::sortDimensionValueArrayAndReturnDimensionsHash($dimensions), $slug]
        );
        if (count($paths) !== 1 || dirname($paths[0]) !== $parentPath) {
            return false;
        }

        // SQL only supplies a candidate. Neos controls visibility and the actual match.
        $path = $parent . '/' . basename($paths[0]);
        $node = $siteNode->getNode($path);
        if (!$node || !$node->getNodeType()->isOfType('Sfi.News:AbstractNews')
            || $node->getProperty('uriPathSegment') !== $slug) {
            return false;
        }
        return $path;
    }
}

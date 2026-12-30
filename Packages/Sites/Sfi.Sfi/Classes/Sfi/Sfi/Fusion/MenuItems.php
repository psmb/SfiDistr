<?php
declare(strict_types=1);

namespace Sfi\Sfi\Fusion;

use Neos\ContentRepository\Domain\Model\NodeInterface;
use Neos\Neos\Fusion\Helper\CachingHelper;
use Neos\Neos\Fusion\MenuItemsImplementation;

class MenuItems extends MenuItemsImplementation
{
    private ?string $workspaceTag = null;

    protected function findMenuStartingPoint()
    {
        $root = parent::findMenuStartingPoint();
        if ($root !== null) {
            $this->trackChildren($root);
        }
        return $root;
    }

    protected function isOnLastLevelOfMenu(NodeInterface $menuItemNode)
    {
        $last = parent::isOnLastLevelOfMenu($menuItemNode);
        if (!$last) {
            $this->trackChildren($menuItemNode);
        }
        return $last;
    }

    // Track even empty levels. A new child won't have an existing node tag.
    private function trackChildren(NodeInterface $parent): void
    {
        $this->runtime->addCacheTag('SfiChildren', md5($parent->getPath()));
    }

    protected function buildMenuItemRecursive(NodeInterface $currentNode)
    {
        // Moves out of a branch must also invalidate the old menu.
        $this->workspaceTag ??= (new CachingHelper())->renderWorkspaceTagForContextNode(
            $currentNode->getContext()->getWorkspaceName()
        );
        $this->runtime->addCacheTag('Node', $this->workspaceTag . '_' . $currentNode->getIdentifier());
        return parent::buildMenuItemRecursive($currentNode);
    }
}

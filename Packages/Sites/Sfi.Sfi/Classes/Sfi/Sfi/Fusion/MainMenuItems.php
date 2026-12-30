<?php
namespace Sfi\Sfi\Fusion;

use Neos\ContentRepository\Domain\Model\NodeInterface;
use Neos\Neos\Fusion\MenuItemsImplementation;

/** Only the expanded columns in MainMenu.html display grandchildren. */
class MainMenuItems extends MenuItemsImplementation
{
    public const COLLAPSED_LEVELS = 2;

    private bool $expanded = false;

    protected function buildMenuItemRecursive(NodeInterface $currentNode)
    {
        if ($this->currentLevel === 1) {
            $this->expanded = in_array($currentNode->getProperty('title'), $this->fusionValue('expandedTitles'), true);
        }
        $item = parent::buildMenuItemRecursive($currentNode);
        if ($item !== null && $this->currentLevel === 1) {
            $item['expanded'] = $this->expanded;
        }
        return $item;
    }

    protected function isOnLastLevelOfMenu(NodeInterface $menuItemNode)
    {
        return (!$this->expanded && $this->currentLevel >= self::COLLAPSED_LEVELS) || parent::isOnLastLevelOfMenu($menuItemNode);
    }
}

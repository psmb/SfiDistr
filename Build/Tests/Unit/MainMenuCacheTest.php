<?php
declare(strict_types=1);

use Neos\ContentRepository\Domain\Model\NodeInterface;
use Neos\ContentRepository\Domain\Service\Context;
use Neos\Fusion\Core\Runtime;
use Neos\Neos\Domain\Service\ContentContext;
use Neos\Neos\Fusion\Helper\CachingHelper;
use PHPUnit\Framework\TestCase;
use Sfi\Sfi\Fusion\MainMenuItems;
use Sfi\Sfi\Helper\SfiHelper;

final class MainMenuCacheTest extends TestCase
{
    private function node(string $path, ?NodeInterface $parent = null, string $workspace = 'live'): NodeInterface
    {
        $context = $this->createMock(Context::class);
        $context->method('getWorkspaceName')->willReturn($workspace);
        $node = $this->createMock(NodeInterface::class);
        $node->method('getContext')->willReturn($context);
        $node->method('getContextPath')->willReturn($path . '@' . $workspace);
        $node->method('getDepth')->willReturn(substr_count($path, '/'));
        $node->method('getParent')->willReturn($parent);
        $node->method('getProperty')->with('title')->willReturn(basename($path));
        return $node;
    }

    public function testOnlyPagesSharingTheSameActiveTrailReuseNavigation(): void
    {
        $site = $this->node('/sites/sfi');
        $column = $this->node('/sites/sfi/today', $site);
        $branch = $this->node('/sites/sfi/today/news', $column);
        $article = $this->node('/sites/sfi/today/news/one', $branch);
        $sibling = $this->node('/sites/sfi/today/news/two', $branch);
        $other = $this->node('/sites/sfi/today/interviews', $column);
        $interview = $this->node('/sites/sfi/today/interviews/story', $other);
        $draft = $this->node('/sites/sfi/today/news/one', $branch, 'user-editor');
        $helper = new SfiHelper();
        $key = fn($node) => $helper->mainMenuKey($site, $node, []);
        self::assertSame($key($article), $key($sibling));
        self::assertNotSame($key($article), $key($branch));
        self::assertNotSame($key($article), $key($interview));
        self::assertSame($draft->getContextPath(), $key($draft));
        self::assertNotSame(
            $helper->mainMenuKey($site, $article, ['today']),
            $helper->mainMenuKey($site, $sibling, ['today'])
        );
    }

    public function testMenuTracksEmptyBranchesAndVisibleItemsButSkipsUnrenderedNews(): void
    {
        $context = $this->createMock(ContentContext::class);
        $context->method('getWorkspaceName')->willReturn('live');
        $node = function (string $path, array $children = []) use ($context) {
            $item = $this->createMock(NodeInterface::class);
            $item->method('getContext')->willReturn($context);
            $item->method('getPath')->willReturn($path);
            $item->method('getIdentifier')->willReturn(basename($path));
            $item->method('getProperty')->with('title')->willReturn(basename($path));
            $item->method('getChildNodes')->willReturn($children);
            $item->method('isVisible')->willReturn(true);
            $item->method('isAccessible')->willReturn(true);
            return $item;
        };
        $story = $node('/sites/sfi/today/news/story');
        $news = $node('/sites/sfi/today/news', [$story]);
        $today = $node('/sites/sfi/today', [$news]);
        $empty = $node('/sites/sfi/study/programs');
        $study = $node('/sites/sfi/study', [$empty]);
        $site = $node('/sites/sfi', [$today, $study]);
        $context->method('getCurrentSiteNode')->willReturn($site);
        $context->method('getNodesOnPath')->willReturn([$site]);
        $runtime = $this->createMock(Runtime::class);
        $runtime->method('getCurrentContext')->willReturn(['documentNode' => $site, 'node' => $site]);
        $runtime->method('evaluate')->willReturnCallback(fn($path) => match (basename($path)) {
            'entryLevel' => 0, 'startingPoint' => $site, 'expandedTitles' => ['study'],
            'maximumLevels' => 4, default => null,
        });
        $runtime->method('render')->willReturn('');
        $tags = [];
        $runtime->method('addCacheTag')->willReturnCallback(static function ($key, $value) use (&$tags) {
            $tags[] = $key . 'DynamicTag_' . $value;
        });
        $menu = new MainMenuItems($runtime, 'menu', 'Neos.Neos:MenuItems');
        self::assertCount(2, $menu->evaluate());
        $helper = new SfiHelper();
        self::assertContains($helper->childrenTag($site), $tags);
        self::assertContains($helper->childrenTag($empty), $tags);
        self::assertNotContains($helper->childrenTag($news), $tags);
        $prefix = 'NodeDynamicTag_' . (new CachingHelper())->renderWorkspaceTagForContextNode('live') . '_';
        self::assertContains($prefix . 'news', $tags);
        self::assertNotContains($prefix . 'story', $tags);
    }
}

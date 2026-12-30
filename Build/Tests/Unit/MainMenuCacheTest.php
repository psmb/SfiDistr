<?php
declare(strict_types=1);

use Neos\ContentRepository\Domain\Model\NodeInterface;
use Neos\ContentRepository\Domain\Service\Context;
use PHPUnit\Framework\TestCase;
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
}

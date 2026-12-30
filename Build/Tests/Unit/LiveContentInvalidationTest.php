<?php
declare(strict_types=1);

use Neos\ContentRepository\Domain\Model\NodeData;
use Neos\ContentRepository\Domain\Model\NodeInterface;
use Neos\ContentRepository\Domain\Model\NodeType;
use Neos\ContentRepository\Domain\Model\Workspace;
use Neos\ContentRepository\Domain\Repository\NodeDataRepository;
use Neos\Fusion\Core\Cache\ContentCache;
use Neos\Neos\Fusion\Cache\ContentCacheFlusher;
use PHPUnit\Framework\TestCase;
use Sfi\Sfi\Helper\SfiHelper;
use Sfi\Sfi\Service\LiveContentInvalidation;

final class LiveContentInvalidationTest extends TestCase
{
    private function workspace(string $name): Workspace
    {
        $workspace = $this->createMock(Workspace::class);
        $workspace->method('getName')->willReturn($name);
        return $workspace;
    }

    public function testRemovalPublishedDirectlyThroughWorkspaceInvalidatesLiveNodeAndAncestors(): void
    {
        $live = $this->workspace('live');
        $node = $this->createMock(NodeInterface::class);
        $node->method('isRemoved')->willReturn(true);
        $node->method('getNodeType')->willReturn($this->createMock(NodeType::class));
        $flusher = $this->createMock(ContentCacheFlusher::class);
        $flusher->expects(self::once())->method('registerNodeChange')->with($node, $live);
        $service = new LiveContentInvalidation();
        (new ReflectionProperty($service, 'flusher'))->setValue($service, $flusher);
        $service->register($node, $this->workspace('user-test'));
        $service->register($node, $live);
    }

    public function testDraftDoesNotInvalidateLiveAndRetaggingFlushesBothListsOnce(): void
    {
        $live = $this->workspace('live');
        $parent = $this->createMock(NodeInterface::class);
        $parent->method('getPath')->willReturn('/sites/sfi/today/news');
        $type = $this->createMock(NodeType::class);
        $type->method('isOfType')->willReturnMap([
            ['Neos.Neos:Document', true], ['Sfi.News:AbstractNews', true],
        ]);
        $article = $this->createMock(NodeInterface::class);
        $article->method('getParentPath')->willReturn($parent->getPath());
        $article->method('getWorkspace')->willReturn($this->workspace('user-test'));
        $article->method('getNodeType')->willReturn($type);
        $article->method('getIdentifier')->willReturn('story');
        $current = $this->createMock(NodeData::class);
        $current->method('getProperty')->with('tags')->willReturn(['new', 'shared']);
        $article->method('getNodeData')->willReturn($current);
        $previous = $this->createMock(NodeData::class);
        $previous->method('getProperty')->with('tags')->willReturn(['old', 'shared']);
        $repository = $this->createMock(NodeDataRepository::class);
        $repository->expects(self::once())->method('findByIdentifierWithoutReduce')
            ->with('story', $live)->willReturn([$previous]);

        $cache = $this->createMock(ContentCache::class);
        $cache->expects(self::once())->method('flushByTags')->with(self::equalToCanonicalizing([
            (new SfiHelper())->childrenTag($parent), 'SfiNewsTag_new', 'SfiNewsTag_old', 'SfiNewsTag_shared',
        ]))->willReturn(4);
        $service = $this->getMockBuilder(LiveContentInvalidation::class)->onlyMethods(['queueHomepage'])->getMock();
        $service->expects(self::once())->method('queueHomepage');
        (new ReflectionProperty($service, 'contentCache'))->setValue($service, $cache);
        (new ReflectionProperty($service, 'nodeDataRepository'))->setValue($service, $repository);

        $service->register($article);
        $service->shutdownObject();
        $service->register($article, $live);
        $service->shutdownObject();
        $service->shutdownObject();
    }
}

<?php
declare(strict_types=1);

use Doctrine\ORM\EntityManagerInterface;
use Neos\ContentRepository\Domain\Model\NodeData;
use Neos\ContentRepository\Domain\Model\NodeInterface;
use Neos\ContentRepository\Domain\Model\Workspace;
use Neos\ContentRepository\Domain\Repository\WorkspaceRepository;
use Neos\ContentRepository\Domain\Service\ContextFactoryInterface;
use Neos\ContentRepository\Domain\Service\NodeTypeManager;
use Neos\ContentRepository\Utility;
use Neos\Flow\Tests\FunctionalTestCase;
use Neos\Fusion\Core\Runtime;
use Neos\Neos\Domain\Service\ContentContext;
use Sfi\News\Fusion\RecentNews;

final class RecentNewsTest extends FunctionalTestCase
{
    protected static $testablePersistenceEnabled = true;

    private function recent(NodeInterface $root): array
    {
        $runtime = $this->createMock(Runtime::class);
        $runtime->method('evaluate')->willReturnCallback(fn($path) => match ($path) {
            'recent/root' => $root,
            'recent/limit' => 3,
            'recent/fallback' => ['draft'],
        });
        return (new RecentNews($runtime, 'recent', 'Sfi.News:RecentNews'))->evaluate();
    }

    public function testLiveSelectionUsesAbsoluteDatesAndSkipsInvisibleCandidates(): void
    {
        $live = new Workspace('live');
        $this->objectManager->get(WorkspaceRepository::class)->add($live);
        $types = $this->objectManager->get(NodeTypeManager::class);
        $manager = $this->objectManager->get(EntityManagerInterface::class);
        $store = function (string $path, string $type, string $language = 'ru') use ($live, $types, $manager): NodeData {
            $id = Utility::buildAutoCreatedChildNodeIdentifier($path, 'fixture');
            $node = new NodeData($path, $live, $id, ['language' => [$language]]);
            $node->setNodeType($types->getNodeType($type));
            $manager->persist($node);
            return $node;
        };
        $store('/sites', 'unstructured');
        $store('/sites/sfi', 'Sfi.Sfi:PageMain');
        $store('/sites/sfi/news', 'Sfi.News:Category');
        $store('/sites/sfi/news/private', 'Sfi.News:Category')->setHidden(true);
        $story = function (string $name, string $time = '15:00 UTC', string $language = 'ru') use ($store): NodeData {
            $node = $store('/sites/sfi/news/' . $name, 'Sfi.News:News', $language);
            $node->setProperty('date', new DateTime('2025-01-08 ' . $time));
            return $node;
        };
        $story('hidden')->setHidden(true);
        $story('private/child');
        $story('removed')->setRemoved(true);
        $story('embargo')->setHiddenBeforeDateTime(new DateTime('+1 day'));
        $story('expired')->setHiddenAfterDateTime(new DateTime('-1 day'));
        $story('other-language', '15:00 UTC', 'en');
        $story('older', '12:00 Europe/Moscow');
        $story('newer', '10:00 UTC');
        $story('tie-second', '09:30 UTC')->setIndex(200);
        $story('tie-first', '09:30 UTC')->setIndex(100);
        $this->persistenceManager->persistAll();

        $context = $this->objectManager->get(ContextFactoryInterface::class)->create([
            'workspaceName' => 'live', 'dimensions' => ['language' => ['ru']],
            'targetDimensions' => ['language' => 'ru'],
        ]);
        $nodes = $this->recent($context->getNode('/sites/sfi/news'));
        self::assertSame(['newer', 'tie-first', 'tie-second'], array_map(fn($node) => $node->getName(), $nodes));
    }

    public function testDraftUsesTheOriginalCollection(): void
    {
        $context = $this->createMock(ContentContext::class);
        $context->method('getWorkspaceName')->willReturn('user-editor');
        $root = $this->createMock(NodeInterface::class);
        $root->method('getContext')->willReturn($context);
        self::assertSame(['draft'], $this->recent($root));
    }
}

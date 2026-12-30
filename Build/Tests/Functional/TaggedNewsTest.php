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
use Neos\Eel\FlowQuery\FlowQuery;
use Neos\Flow\Tests\FunctionalTestCase;
use Neos\Fusion\Core\Runtime;
use Neos\Neos\Domain\Service\ContentContext;
use Sfi\News\Fusion\TaggedNews;

final class TaggedNewsTest extends FunctionalTestCase
{
    protected static $testablePersistenceEnabled = true;

    private function tagged(NodeInterface $site, NodeInterface $tag, ?array $fallback = null): array
    {
        $runtime = $this->createMock(Runtime::class);
        $runtime->method('evaluate')->willReturnCallback(fn($path) => match ($path) {
            'tagged/site' => $site,
            'tagged/tag' => $tag,
            'tagged/fallback' => $fallback ?? self::fail('Live search loaded the full collection'),
        });
        return (new TaggedNews($runtime, 'tagged', 'Sfi.News:TaggedNews'))->evaluate();
    }

    public function testResultsMatchFlowQueryIncludingOrderVisibilityAndSite(): void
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
        $store('/sites/other', 'Sfi.Sfi:PageMain');
        $tag = $store('/sites/sfi/tag', 'Sfi.Sfi:PageTag');
        $other = $store('/sites/sfi/other', 'Sfi.Sfi:PageTag');
        $story = function (string $name, string $language = 'ru') use ($store, $tag, $other): NodeData {
            $node = $store('/sites/sfi/' . $name, 'Sfi.News:News', $language);
            $node->setProperty('tags', [$other, $tag]);
            return $node;
        };
        $story('second')->setIndex(200);
        $story('first')->setIndex(100);
        $story('hidden')->setHidden(true);
        $story('removed')->setRemoved(true);
        $story('future')->setHiddenBeforeDateTime(new DateTime('+1 day'));
        $story('english', 'en');
        $store('/sites/other/story', 'Sfi.News:News')->setProperty('tags', [$tag]);
        $store('/sites/sfi/mention', 'Sfi.News:News')->setProperty('title', $tag->getIdentifier());
        $this->persistenceManager->persistAll();

        $context = $this->objectManager->get(ContextFactoryInterface::class)->create([
            'workspaceName' => 'live', 'dimensions' => ['language' => ['ru']],
            'targetDimensions' => ['language' => 'ru'],
        ]);
        $site = $context->getNode('/sites/sfi');
        $tagNode = $context->getNode('/sites/sfi/tag');
        $expected = (new FlowQuery([$site]))->find('[instanceof Sfi.News:AbstractNews]')->filterByReference('tags', $tagNode)->get();
        $actual = $this->tagged($site, $tagNode);
        self::assertSame(['first', 'second'], array_map(fn($node) => $node->getName(), $actual));
        self::assertSame($expected, $actual);
    }

    public static function contextsRequiringVariantResolution(): iterable
    {
        yield 'draft' => ['user-editor', false, ['ru']];
        yield 'live preview' => ['live', true, ['ru']];
        yield 'translation fallback' => ['live', false, ['en', 'ru']];
    }

    /** @dataProvider contextsRequiringVariantResolution */
    public function testFiltersTheOriginalCollection(string $workspace, bool $backend, array $languages): void
    {
        $context = $this->createMock(ContentContext::class);
        $context->method('getWorkspaceName')->willReturn($workspace);
        $context->method('isInBackend')->willReturn($backend);
        $context->method('getDimensions')->willReturn(['language' => $languages]);
        $site = $this->createMock(NodeInterface::class);
        $site->method('getContext')->willReturn($context);
        $tag = $this->createMock(NodeInterface::class);
        $story = $this->createMock(NodeInterface::class);
        $story->method('getProperty')->with('tags')->willReturn([$tag]);
        self::assertSame([$story], $this->tagged($site, $tag, [$story]));
        self::assertSame([], $this->tagged($site, $tag, []));
    }
}

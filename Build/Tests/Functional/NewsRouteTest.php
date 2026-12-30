<?php
declare(strict_types=1);

use Doctrine\ORM\EntityManagerInterface;
use Neos\ContentRepository\Domain\Model\NodeData;
use Neos\ContentRepository\Domain\Model\Workspace;
use Neos\ContentRepository\Domain\Repository\WorkspaceRepository;
use Neos\ContentRepository\Domain\Service\NodeTypeManager;
use Neos\ContentRepository\Utility;
use Neos\Flow\Mvc\Routing\Dto\RouteParameters;
use Neos\Flow\Tests\FunctionalTestCase;
use Neos\Neos\Domain\Model\Site;
use Neos\Neos\Domain\Repository\SiteRepository;
use Neos\Neos\Domain\Service\ContentDimensionPresetSourceInterface;
use Sfi\News\Routing\NewsRoutePartHandler;

final class NewsRouteTest extends FunctionalTestCase
{
    protected static $testablePersistenceEnabled = true;

    public function testOnlyUniqueVisiblePublicArticlesMatch(): void
    {
        $site = new Site('sfi');
        $site->setState(Site::STATE_ONLINE);
        $site->setSiteResourcesPackageKey('Sfi.Sfi');
        $this->objectManager->get(SiteRepository::class)->add($site);
        $live = new Workspace('live');
        $this->objectManager->get(WorkspaceRepository::class)->add($live);
        $types = $this->objectManager->get(NodeTypeManager::class);
        $manager = $this->objectManager->get(EntityManagerInterface::class);
        // SQLite's JSON_EXTRACT already returns unquoted strings.
        $manager->getConnection()->getNativeConnection()->sqliteCreateFunction('JSON_UNQUOTE', fn($s) => $s);
        $store = function (string $path, string $type, string $slug, string $language = 'ru') use ($manager, $live, $types): NodeData {
            $id = Utility::buildAutoCreatedChildNodeIdentifier($path, 'fixture');
            $node = new NodeData($path, $live, $id, ['language' => [$language]]);
            $node->setNodeType($types->getNodeType($type));
            $node->setProperty('uriPathSegment', $slug);
            $manager->persist($node);
            return $node;
        };
        $store('/sites', 'unstructured', '');
        $store('/sites/sfi', 'Sfi.Sfi:PageMain', 'sfi');
        $store('/sites/sfi/a', 'Sfi.News:Category', 'sfi-today');
        $store('/sites/sfi/a/b', 'Sfi.News:Category', 'news');
        $story = fn($name, $slug, $language = 'ru') => $store('/sites/sfi/a/b/' . $name, 'Sfi.News:News', $slug, $language);
        $story('one', 'public-story');
        $story('translation', 'public-story', 'en');
        $story('two', 'duplicate');
        $story('three', 'duplicate');
        $story('four', 'hidden')->setHidden(true);
        $story('five', 'future')->setHiddenBeforeDateTime(new DateTime('+1 day'));
        $story('six', 'removed')->setRemoved(true);
        $this->persistenceManager->persistAll();

        // The framework test configuration defaults to en_US instead of SFI's ru.
        $handler = $this->objectManager->get(NewsRoutePartHandler::class);
        $source = $this->createMock(ContentDimensionPresetSourceInterface::class);
        $source->method('getAllPresets')->willReturn([
            'language' => ['defaultPreset' => 'ru', 'presets' => ['ru' => ['values' => ['ru']]]],
        ]);
        $source->method('isPresetCombinationAllowedByConstraints')->willReturn(true);
        $this->inject($handler, 'contentDimensionPresetSource', $source);
        $this->inject($handler, 'supportEmptySegmentForDimensions', true);
        $handler->setName('node');
        $handler->setSplitString('.html');
        $params = RouteParameters::createEmpty()->withParameter('requestUriHost', 'sfi.test');
        $path = 'public-story.html';
        $result = $handler->matchWithParameters($path, $params);
        self::assertNotFalse($result);
        self::assertStringStartsWith('/sites/sfi/a/b/one@live', $result->getMatchedValue());
        self::assertSame('.html', $path);

        foreach (['duplicate', 'hidden', 'future', 'removed', 'missing', 'public-story@user-editor', 'public-story~p2'] as $slug) {
            $path = $slug . '.html';
            self::assertFalse($handler->matchWithParameters($path, $params), $slug);
            self::assertSame($slug . '.html', $path);
        }
        $values = ['node' => $result->getMatchedValue()];
        self::assertFalse($handler->resolve($values));
    }
}

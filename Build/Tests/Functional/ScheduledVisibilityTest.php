<?php
declare(strict_types=1);

use Doctrine\ORM\EntityManagerInterface;
use Neos\ContentRepository\Domain\Model\NodeData;
use Neos\ContentRepository\Domain\Model\Workspace;
use Neos\ContentRepository\Domain\Repository\WorkspaceRepository;
use Neos\ContentRepository\Domain\Service\NodeTypeManager;
use Neos\ContentRepository\Utility;
use Neos\Flow\Cache\CacheManager;
use Neos\Flow\Tests\FunctionalTestCase;
use Neos\Neos\Fusion\Cache\ContentCacheFlusher;
use Neos\Neos\Fusion\Helper\CachingHelper;
use Sfi\Sfi\Service\LiveContentInvalidation;
use Sfi\Sfi\Service\ScheduledVisibility;

final class ScheduledVisibilityTest extends FunctionalTestCase
{
    protected static $testablePersistenceEnabled = true;

    public function testVisibilityWindowInvalidatesNewlyVisibleAndExpiredLiveItemsOnce(): void
    {
        $live = new Workspace('live');
        $draft = new Workspace('user-editor', $live);
        $repository = $this->objectManager->get(WorkspaceRepository::class);
        $repository->add($live);
        $repository->add($draft);
        $manager = $this->objectManager->get(EntityManagerInterface::class);
        $type = $this->objectManager->get(NodeTypeManager::class)->getNodeType('Sfi.News:Category');
        $store = static function (string $name, Workspace $workspace) use ($manager, $type): NodeData {
            $id = Utility::buildAutoCreatedChildNodeIdentifier($name, 'fixture');
            $node = new NodeData('/sites/sfi/' . $name, $workspace, $id, ['language' => ['ru']]);
            $node->setNodeType($type);
            $manager->persist($node);
            return $node;
        };
        $from = new DateTimeImmutable('-2 minutes');
        $until = new DateTimeImmutable();
        $store('start', $live)->setHiddenBeforeDateTime($from);
        $end = $store('end', $live);
        $end->setHiddenAfterDateTime($from->modify('+1 minute'));
        $store('next', $live)->setHiddenBeforeDateTime($until);
        $store('draft', $draft)->setHiddenAfterDateTime($from);
        $hidden = $store('hidden', $live);
        $hidden->setHidden(true);
        $hidden->setHiddenBeforeDateTime($from);
        $manager->flush();
        $cache = $this->objectManager->get(CacheManager::class)->getCache('Neos_Fusion_Content');
        $workspace = (new CachingHelper())->renderWorkspaceTagForContextNode('live');
        $cache->set('scheduled_menu', 'old', [LiveContentInvalidation::childrenTag('/sites/sfi')]);
        $cache->set('scheduled_page', 'old', ['Node_' . $workspace . '_' . $end->getIdentifier()]);
        $cache->set('unaffected', 'keep', [LiveContentInvalidation::childrenTag('/sites/sfi/other')]);

        $service = $this->objectManager->get(ScheduledVisibility::class);
        self::assertSame(2, $service->registerChanges($from, $until));
        $this->objectManager->get(ContentCacheFlusher::class)->shutdownObject();
        $this->objectManager->get(LiveContentInvalidation::class)->shutdownObject();
        self::assertFalse($cache->has('scheduled_menu'));
        self::assertFalse($cache->has('scheduled_page'));
        self::assertSame('keep', $cache->get('unaffected'));
        self::assertSame(1, $service->registerChanges($until, $until->modify('+1 minute')));
    }
}

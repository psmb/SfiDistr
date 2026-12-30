<?php
declare(strict_types=1);

namespace Sfi\Sfi\Service;

use Doctrine\ORM\EntityManagerInterface;
use Neos\ContentRepository\Domain\Factory\NodeFactory;
use Neos\ContentRepository\Domain\Model\NodeData;
use Neos\Flow\Annotations as Flow;
use Neos\Neos\Fusion\Cache\ContentCacheFlusher;

/**
 * Time can change menu and list membership without a publish signal. Use the
 * same invalidation paths, including for nodes that have just become hidden.
 * @Flow\Scope("singleton")
 */
class ScheduledVisibility
{
    /** @Flow\Inject */
    protected EntityManagerInterface $entityManager;

    /** @Flow\Inject */
    protected NodeFactory $nodeFactory;

    /** @Flow\Inject */
    protected ContentCacheFlusher $flusher;

    /** @Flow\Inject */
    protected LiveContentInvalidation $liveInvalidation;

    public function registerChanges(\DateTimeInterface $since, \DateTimeInterface $until): int
    {
        $changes = $this->entityManager->createQueryBuilder()
            ->select('n')->from(NodeData::class, 'n')
            ->where("IDENTITY(n.workspace) = 'live' AND n.removed = false AND n.hidden = false")
            ->andWhere('(n.hiddenBeforeDateTime >= :since AND n.hiddenBeforeDateTime < :until)
                     OR (n.hiddenAfterDateTime >= :since AND n.hiddenAfterDateTime < :until)')
            ->setParameter('since', $since)
            ->setParameter('until', $until)
            ->getQuery()->getResult();

        foreach ($changes as $data) {
            $context = $this->nodeFactory->createContextMatchingNodeData($data);
            $node = $this->nodeFactory->createFromNodeData($data, $context);
            if ($node !== null) {
                $this->flusher->registerNodeChange($node);
                $this->liveInvalidation->register($node);
            }
        }
        return count($changes);
    }
}

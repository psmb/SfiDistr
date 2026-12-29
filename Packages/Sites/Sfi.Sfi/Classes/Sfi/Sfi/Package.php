<?php
namespace Sfi\Sfi;
use Neos\Flow\Annotations as Flow;
use Neos\Flow\Package\Package as BasePackage;
use Neos\Flow\Core\Bootstrap;
use Neos\Flow\Persistence\PersistenceManagerInterface;
use Neos\ContentRepository\Domain\Model\Workspace;
/**
 * Psmb.Newsletter
 */
class Package extends BasePackage
{
    /**
     * Capture firstPublicationDateTime property of a node when first publishing to live workspace
     * @param Bootstrap $bootstrap The current bootstrap
     * @return void
     */
    public function boot(Bootstrap $bootstrap)
    {
        $dispatcher = $bootstrap->getSignalSlotDispatcher();
        // Best effort only. A missing marker must never prevent an editor
        // from publishing. The hourly refresh also runs without one.
        $dispatcher->connect(Workspace::class, 'afterNodePublishing', static function ($node, $targetWorkspace) {
            try {
                if ($targetWorkspace->getName() === 'live'
                    && preg_match('~^/sites/sfi/(?:study|about/svedeniya-ob-sfi)(?:/|$)~', $node->getPath())) {
                    if (!@touch(FLOW_PATH_DATA . 'Persistent/education.pending')) {
                        error_log('Unable to queue the education refresh');
                    }
                }
            } catch (\Throwable $failure) {
                error_log('Unable to queue the education refresh: ' . $failure->getMessage());
            }
        });
        $dispatcher->connect(Workspace::class, 'beforeNodePublishing', function ($node, $targetWorkspace) use ($bootstrap) {
          $bootstrap->getObjectManager()->get(PersistenceManagerInterface::class)->persistAll();
            if (
                $targetWorkspace->getName() === 'live' &&
                $node->isHidden() !== TRUE &&
                $node->getProperty('firstPublicationDateTime') == new \DateTime('1990-01-01')
            ) {
                $node->setProperty('firstPublicationDateTime', new \DateTime());
                $bootstrap->getObjectManager()->get(PersistenceManagerInterface::class)->persistAll();
            }
        });
    }
}

<?php

use Doctrine\ORM\EntityManagerInterface;
use Neos\ContentRepository\Domain\Model\NodeData;
use Neos\ContentRepository\Domain\Model\Workspace;
use Neos\ContentRepository\Domain\Repository\WorkspaceRepository;
use Neos\ContentRepository\Domain\Service\ContextFactoryInterface;
use Neos\ContentRepository\Domain\Service\NodeTypeManager;
use Neos\ContentRepository\Utility;
use Neos\Flow\Tests\FunctionalTestCase;
use Neos\Neos\Domain\Model\Site;
use Psmb\Newsletter\Service\FusionMailService;

final class NewsletterLinkTest extends FunctionalTestCase
{
    protected static $testablePersistenceEnabled = true;

    public function testFundraisingLetterLinksAMentionedPersonWithoutAnIncomingRequest(): void
    {
        // Keep the site path distinct since Fusion memoizes glossary terms by site across tests.
        $site = new Site('newsletter');
        $site->setSiteResourcesPackageKey('Sfi.Sfi');
        $site->setState(Site::STATE_ONLINE);
        $manager = $this->objectManager->get(EntityManagerInterface::class);
        $manager->persist($site);
        $live = new Workspace('live');
        $this->objectManager->get(WorkspaceRepository::class)->add($live);
        $types = $this->objectManager->get(NodeTypeManager::class);
        $store = function (string $path, string $type) use ($manager, $live, $types): NodeData {
            $id = Utility::buildAutoCreatedChildNodeIdentifier($path, 'fixture');
            $node = new NodeData($path, $live, $id, ['language' => ['ru']]);
            $node->setNodeType($types->getNodeType($type));
            $manager->persist($node);
            return $node;
        };
        $store('/sites', 'unstructured');
        $store('/sites/newsletter', 'Sfi.Sfi:PageMain');
        $person = $store('/sites/newsletter/person', 'Sfi.Sfi:Person');
        $person->setProperty('uriPathSegment', 'example-speaker');
        $person->setProperty('replaceVariants', 'Example Speaker');
        $store('/sites/newsletter/report', 'Sfi.Sfi:AutomatedNewsletter')->setProperty('title', 'Report');
        $store('/sites/newsletter/report/main', 'Neos.Neos:ContentCollection');
        $store('/sites/newsletter/report/main/text', 'Neos.NodeTypes:Text')->setProperty('text', '<p>Thank you, Example Speaker!</p>');
        $this->persistenceManager->persistAll();

        $dimensions = ['language' => ['ru']];
        $context = $this->objectManager->get(ContextFactoryInterface::class)->create([
            'workspaceName' => 'live', 'dimensions' => $dimensions, 'currentSite' => $site,
        ]);
        $letter = $this->objectManager->get(FusionMailService::class)->generateSubscriptionLetter(
            ['email' => 'test@example.invalid', 'name' => 'Test'],
            ['renderer' => 'Sfi.Sfi:FundraisingMail', 'dimensions' => $dimensions],
            $context->getNode('/sites/newsletter/report')
        );
        self::assertMatchesRegularExpression('~href="https?://[^"]+/example-speaker\.html"[^>]*>Example Speaker</a>~', $letter['body']);
    }
}

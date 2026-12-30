<?php
namespace Sfi\Sfi\Helper;

use Neos\ContentRepository\Domain\Model\NodeInterface;
use Neos\Flow\Annotations as Flow;
use Neos\Eel\ProtectedContextAwareInterface;
use Sfi\Sfi\Fusion\MainMenuItems;
use Sfi\Sfi\Service\LiveContentInvalidation;

class SfiHelper implements ProtectedContextAwareInterface
{
    /**
     * @Flow\Inject
     * @var \Neos\Flow\Security\Cryptography\HashService
     */
    protected $hashService;

    /**
     * @param string $template
     * @param array $variables
     * @return string
     */
    public function generateHmac($content)
    {
        return $this->hashService->generateHmac($content);
    }

    /**
     * @param string $url
     * @return array
     */
    public function fetch($url)
    {
        $raw = file_get_contents($url);
        return json_decode($raw, true);
    }

    public function number_format($number , $decimals = 0, $dec_point = ".", $thousands_sep = ",")
    {
        return number_format($number, $decimals, $dec_point, $thousands_sep);
    }

    public function sortByLastName($nodes)
    {
        \usort($nodes, function ($a, $b) {
            $authorAExploded = explode(' ', $a->getProperty('author'));
            $authorBExploded = explode(' ', $b->getProperty('author'));
            $lastNameA = end($authorAExploded);
            $lastNameB = end($authorBExploded);
            $lastNameA = $lastNameA ? $lastNameA : 'яяя';
            $lastNameB = $lastNameB ? $lastNameB : 'яяя';
            return strcasecmp($lastNameA, $lastNameB);
        });
        return $nodes;
    }

    public function childrenTag(?NodeInterface $parent): string
    {
        return $parent ? LiveContentInvalidation::childrenTag($parent->getPath()) : '';
    }

    /** Descendants below the last visible level share the same active menu trail. */
    public function mainMenuKey(NodeInterface $site, NodeInterface $document, array $expandedTitles): string
    {
        $key = $document->getContextPath();
        $depth = $site->getDepth() + MainMenuItems::COLLAPSED_LEVELS;
        if ($document->getDepth() <= $depth || $document->getContext()->getWorkspaceName() !== 'live') {
            return $key;
        }

        $branch = $document->getParent();
        while ($branch && $branch->getDepth() > $depth) {
            $branch = $branch->getParent();
        }
        $column = $branch?->getParent();
        if (!$column || in_array($column->getProperty('title'), $expandedTitles, true)) {
            return $key;
        }

        // The branch itself is current on its own page, but active on descendants.
        return 'active:' . $branch->getContextPath();
    }

    /**
     * All methods are considered safe
     *
     * @param string $methodName
     * @return boolean
     */
    public function allowsCallOfMethod($methodName)
    {
        return true;
    }
}

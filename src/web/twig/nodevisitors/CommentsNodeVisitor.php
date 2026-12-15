<?php
/**
 * Template Comments plugin for Craft CMS
 *
 * Adds a HTML comment to demarcate each Twig template that is included or extended.
 *
 * @link      https://nystudio107.com/
 * @copyright Copyright (c)  nystudio107
 */

namespace nystudio107\templatecomments\web\twig\nodevisitors;

use nystudio107\templatecomments\web\twig\nodes\CommentsNode;
use Twig\Environment;
use Twig\Node\BlockReferenceNode;
use Twig\Node\ConfigNode;
use Twig\Node\ModuleNode;
use Twig\Node\Node;
use Twig\Node\Nodes;
use Twig\Node\TextNode;
use Twig\NodeVisitor\NodeVisitorInterface;

/**
 * Makes templates wrapped in a {% comments %} tag look like Twig expects.
 *
 * CommentTemplateLoader wraps every template in {% comments %}, so tags that Twig expects at
 * the root of a template, such as {% extends %}, {% macro %}, and the {% block %} tags of a
 * child template, end up inside that tag instead. Without this visitor:
 *
 * - each block of a child template would render a second time, in place, before the parent
 * - Twig would throw a "A "block" tag cannot be under a "comments" tag" SyntaxError
 * - Twig would deprecate using {% extends %} and {% macro %} outside the root of a template
 *
 * It runs before Twig's own checks. It moves those config tags out to the root, and in child
 * templates it removes the block references from the {% comments %} tag, as Twig does at the root.
 *
 * @author    nystudio107
 * @package   TemplateComments
 * @since     5.0.7
 */
class CommentsNodeVisitor implements NodeVisitorInterface
{
    public function enterNode(Node $node, Environment $env): Node
    {
        if (!$node instanceof ModuleNode) {
            return $node;
        }

        $hasParent = $node->hasNode('parent');
        $body = $node->getNode('body');
        $root = $body->getNode('0');
        // Parser::subparse() returns a single node as-is, rather than wrapping it in Nodes
        $rootNodes = $root instanceof Nodes || Node::class === $root::class ? $root : [$root];
        $hoisted = [];

        foreach ($rootNodes as $rootNode) {
            if (!$rootNode instanceof CommentsNode || !$rootNode->hasNode('body')) {
                continue;
            }

            $commentsBody = $rootNode->getNode('body');
            if ($commentsBody instanceof Nodes || Node::class === $commentsBody::class) {
                foreach ($commentsBody as $k => $n) {
                    if ($this->shouldRemove($n, $hasParent, $hoisted)) {
                        $commentsBody->removeNode($k);
                    }
                }
            } elseif ($this->shouldRemove($commentsBody, $hasParent, $hoisted)) {
                $rootNode->removeNode('body');
            }
        }

        if ($hoisted) {
            $body->setNode('0', new Nodes([...$hoisted, $root], $root->getTemplateLine()));
        }

        return $node;
    }

    /**
     * Returns whether a node should be removed from the {% comments %} tag, collecting config tags
     * such as {% extends %} and {% macro %} to move to the root of the template.
     */
    private function shouldRemove(Node $node, bool $hasParent, array &$hoisted): bool
    {
        if ($node instanceof ConfigNode) {
            $hoisted[] = $node;
            return true;
        }

        return $hasParent && ($node instanceof BlockReferenceNode || ($node instanceof TextNode && $node->isBlank()));
    }

    public function leaveNode(Node $node, Environment $env): ?Node
    {
        return $node;
    }

    public function getPriority(): int
    {
        // Run before Twig's CorrectnessNodeVisitor (-255)
        return -256;
    }
}

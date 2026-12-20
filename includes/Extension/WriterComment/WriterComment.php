<?php
/**
 * WriterComment.
 *
 * @package BristleconeMarkdown
 */

declare(strict_types=1);

namespace Bristlecone\Markdown\Extension\WriterComment;

use League\CommonMark\Node\Block\AbstractBlock;

/**
 * An unpublished `//` comment line.
 */
final class WriterComment extends AbstractBlock {
}

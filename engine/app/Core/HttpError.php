<?php
namespace Town\Core;

/** Stop here and show a friendly page. The message is written for the person who sees it, the code for a script. */
final class HttpError extends \RuntimeException
{
    /** @param array<string,string> $fields what is wrong, by field of a form */
    public function __construct(public readonly int $status, string $message = '', public readonly string $what = '', public readonly array $fields = []) { parent::__construct($message); }
}

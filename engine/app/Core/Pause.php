<?php
namespace Town\Core;

/** The town cannot open right now, but soon. Shown without the database, because that may be in the middle of something. */
final class Pause extends \RuntimeException
{
    public function __construct(string $why, public readonly int $again = 30) { parent::__construct($why); }
}

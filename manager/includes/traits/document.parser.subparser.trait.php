<?php

trait DocumentParserSubParserTrait
{
}

if (!class_exists('SubParser')) {
    /**
     * @deprecated Use DocumentParser methods directly.
     */
    class SubParser
    {
        use DocumentParserSubParserTrait;
    }
}

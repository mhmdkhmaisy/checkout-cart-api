<?php

namespace App\Services\Wiki;

use RuntimeException;

/** Someone saved the page after the editor opened it; the editor's text is kept and nothing is overwritten. */
class WikiEditConflict extends RuntimeException
{
}

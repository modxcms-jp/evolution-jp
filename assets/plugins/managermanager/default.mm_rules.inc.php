<?php
if (!defined('MODX_BASE_PATH') || strpos(str_replace('\\', '/', __FILE__), MODX_BASE_PATH) !== 0) exit;

// MM rules can go in here, instead of a chunk
// If you copy them to a chunk, don't include the opening and closing PHP tags

// ------------------------ INSERT YOUR RULES HERE --------------------
// See mm_rules.inc.php.example and documentation
// To use it, copy this file to assets/app/managermanager/mm_rules.inc.php
// and enter that path as the Configuration Chunk of the plugin

mm_default('pub_date'); // Always make today's date the publication date
mm_widget_showimagetvs(); // Always give a preview of Image TVs


// ------------------------ END OF RULES --------------------


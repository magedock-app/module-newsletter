<?php
/**
 * MageDock_Newsletter: Newsletter subscribers, queue, templates and problem reports for the MageDock app.
 */
declare(strict_types=1);

use Magento\Framework\Component\ComponentRegistrar;

ComponentRegistrar::register(ComponentRegistrar::MODULE, 'MageDock_Newsletter', __DIR__);

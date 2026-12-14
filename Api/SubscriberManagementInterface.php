<?php
declare(strict_types=1);

namespace MageDock\Newsletter\Api;

use MageDock\Core\Api\Data\ResultInterface;

/**
 * Marketing > Newsletter Subscribers.
 */
interface SubscriberManagementInterface
{
    /**
     * @param int $page
     * @param int $pageSize
     * @param string $sort
     * @param string $dir
     * @param string $search
     * @param string $filters JSON object
     * @return \MageDock\Core\Api\Data\ResultInterface
     */
    public function getList(
        int $page = 1,
        int $pageSize = 20,
        string $sort = '',
        string $dir = '',
        string $search = '',
        string $filters = ''
    ): ResultInterface;

    /**
     * @param int[] $ids
     * @return \MageDock\Core\Api\Data\ResultInterface
     */
    public function unsubscribe(array $ids): ResultInterface;

    /**
     * @param int[] $ids
     * @return \MageDock\Core\Api\Data\ResultInterface
     */
    public function delete(array $ids): ResultInterface;
}

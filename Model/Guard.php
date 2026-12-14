<?php
declare(strict_types=1);

namespace MageDock\Newsletter\Model;

use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Exception\AuthorizationException;
use Magento\Framework\Exception\InputException;

/**
 * ACL and id checks shared by the newsletter services.
 */
class Guard
{
    public function __construct(private readonly AuthorizationInterface $authorization)
    {
    }

    public function allows(string $resource): bool
    {
        return $this->authorization->isAllowed($resource);
    }

    public function require(string $resource): void
    {
        if (!$this->authorization->isAllowed($resource)) {
            throw new AuthorizationException(__('The consumer isn\'t authorized to access %resources.', ['resources' => $resource]));
        }
    }

    /**
     * @return int[]
     */
    public function ids(array $ids, string $message): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
        if (!$ids) {
            throw new InputException(__($message));
        }
        return $ids;
    }

    public function values($values): array
    {
        if (!is_array($values)) {
            throw new InputException(__('"values" must be an object.'));
        }
        return $values;
    }
}

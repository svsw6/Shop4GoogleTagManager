<?php declare(strict_types=1);

namespace Shop4GoogleTagManager\Service\Ecommerce;

use Shopware\Core\Content\Product\Aggregate\ProductManufacturer\ProductManufacturerCollection;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Criteria;
use Symfony\Contracts\Service\ResetInterface;

class ManufacturerNameResolver implements ResetInterface
{
    /** @var array<string, array<string, string|null>> */
    private array $cache = [];

    /**
     * @param EntityRepository<ProductManufacturerCollection> $manufacturerRepository
     */
    public function __construct(
        private readonly EntityRepository $manufacturerRepository,
    ) {
    }

    /**
     * @param list<string|null> $manufacturerIds
     *
     * @return array<string, string>
     */
    public function resolve(array $manufacturerIds, Context $context): array
    {
        $ids = array_values(array_unique(array_filter($manufacturerIds)));
        if ($ids === []) {
            return [];
        }

        $cacheKey = $context->getLanguageId();
        $known = $this->cache[$cacheKey] ?? [];

        $missing = array_values(array_diff($ids, array_keys($known)));
        if ($missing !== []) {
            $known += $this->load($missing, $context);
            $this->cache[$cacheKey] = $known;
        }

        return array_filter(array_intersect_key($known, array_flip($ids)), '\is_string');
    }

    public function reset(): void
    {
        $this->cache = [];
    }

    /**
     * @param list<string> $manufacturerIds
     *
     * @return array<string, string|null>
     */
    private function load(array $manufacturerIds, Context $context): array
    {
        $names = array_fill_keys($manufacturerIds, null);

        $manufacturers = $this->manufacturerRepository->search(new Criteria($manufacturerIds), $context)->getEntities();
        foreach ($manufacturers as $manufacturer) {
            $name = $manufacturer->getTranslation('name') ?? $manufacturer->getName();
            if (\is_string($name) && $name !== '') {
                $names[$manufacturer->getId()] = $name;
            }
        }

        return $names;
    }
}

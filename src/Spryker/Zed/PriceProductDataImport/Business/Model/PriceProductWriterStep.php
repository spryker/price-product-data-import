<?php

/**
 * MIT License
 * For full license information, please view the LICENSE file that was distributed with this source code.
 */

namespace Spryker\Zed\PriceProductDataImport\Business\Model;

use Orm\Zed\PriceProduct\Persistence\Map\SpyPriceTypeTableMap;
use Orm\Zed\PriceProduct\Persistence\SpyPriceProduct;
use Orm\Zed\PriceProduct\Persistence\SpyPriceProductDefault;
use Orm\Zed\PriceProduct\Persistence\SpyPriceProductQuery;
use Orm\Zed\PriceProduct\Persistence\SpyPriceProductStore;
use Orm\Zed\PriceProduct\Persistence\SpyPriceProductStoreQuery;
use Orm\Zed\PriceProduct\Persistence\SpyPriceType;
use Orm\Zed\PriceProduct\Persistence\SpyPriceTypeQuery;
use Spryker\Zed\DataImport\Business\Exception\DataKeyNotFoundInDataSetException;
use Spryker\Zed\DataImport\Business\Model\DataImportStep\DataImportStepInterface;
use Spryker\Zed\DataImport\Business\Model\DataImportStep\PublishAwareStep;
use Spryker\Zed\DataImport\Business\Model\DataSet\DataSetInterface;
use Spryker\Zed\PriceProduct\Dependency\PriceProductEvents;
use Spryker\Zed\PriceProductDataImport\Business\Model\DataSet\PriceProductDataSet;
use Spryker\Zed\Product\Dependency\ProductEvents;

class PriceProductWriterStep extends PublishAwareStep implements DataImportStepInterface
{
    /**
     * Price type ids by name, read once per import run instead of once per row.
     *
     * @var array<string, int>
     */
    protected array $idPriceTypeCache = [];

    /**
     * Price types this run created. Their ids are not cached: the creating transaction can still be rolled back.
     *
     * @var array<string, bool>
     */
    protected array $createdPriceTypeNames = [];

    /**
     * @param \Spryker\Zed\DataImport\Business\Model\DataSet\DataSetInterface $dataSet
     *
     * @throws \Spryker\Zed\DataImport\Business\Exception\DataKeyNotFoundInDataSetException
     *
     * @return void
     */
    public function execute(DataSetInterface $dataSet): void
    {
        $priceProductQuery = SpyPriceProductQuery::create();
        $priceProductQuery->filterByFkPriceType($this->getIdPriceType($dataSet[PriceProductDataSet::KEY_PRICE_TYPE]));

        if (empty($dataSet[PriceProductDataSet::KEY_ABSTRACT_SKU]) && empty($dataSet[PriceProductDataSet::KEY_CONCRETE_SKU])) {
            throw new DataKeyNotFoundInDataSetException(sprintf(
                'One of "%s" or "%s" must be in the data set. Given: "%s"',
                PriceProductDataSet::KEY_ABSTRACT_SKU,
                PriceProductDataSet::KEY_CONCRETE_SKU,
                implode(', ', array_keys($dataSet->getArrayCopy())),
            ));
        }

        if (!empty($dataSet[PriceProductDataSet::KEY_ABSTRACT_SKU])) {
            $priceProductQuery->filterByFkProductAbstract($dataSet[PriceProductDataSet::ID_PRODUCT_ABSTRACT]);
            $this->addPublishEvents(PriceProductEvents::PRICE_ABSTRACT_PUBLISH, $dataSet[PriceProductDataSet::ID_PRODUCT_ABSTRACT]);
            $this->addPublishEvents(ProductEvents::PRODUCT_ABSTRACT_PUBLISH, $dataSet[PriceProductDataSet::ID_PRODUCT_ABSTRACT]);
        } else {
            $this->addPublishEvents(PriceProductEvents::PRICE_CONCRETE_PUBLISH, $dataSet[PriceProductDataSet::ID_PRODUCT_CONCRETE]);
            $priceProductQuery->filterByFkProduct($dataSet[PriceProductDataSet::ID_PRODUCT_CONCRETE]);
        }

        $productPriceEntity = $priceProductQuery->findOneOrCreate();
        $productPriceEntity->save();

        $priceProductStoreEntity = $this->getPriceProductStoreEntityWithDefaultDimension($dataSet, $productPriceEntity);
        $priceProductStoreEntity->save();

        $this->savePriceProductDefault($priceProductStoreEntity);
    }

    protected function getIdPriceType(string $priceTypeName): int
    {
        if (isset($this->idPriceTypeCache[$priceTypeName])) {
            return $this->idPriceTypeCache[$priceTypeName];
        }

        $priceTypeEntity = $this->findOrCreatePriceTypeEntity($priceTypeName);

        if ($priceTypeEntity->isNew() || $priceTypeEntity->isModified()) {
            $priceTypeEntity->setPriceModeConfiguration(SpyPriceTypeTableMap::COL_PRICE_MODE_CONFIGURATION_BOTH);
            $priceTypeEntity->save();
            $this->createdPriceTypeNames[$priceTypeName] = true;
        }

        $idPriceType = $priceTypeEntity->getIdPriceType();

        if (!isset($this->createdPriceTypeNames[$priceTypeName])) {
            $this->idPriceTypeCache[$priceTypeName] = $idPriceType;
        }

        return $idPriceType;
    }

    protected function findOrCreatePriceTypeEntity(string $priceTypeName): SpyPriceType
    {
        return SpyPriceTypeQuery::create()
            ->filterByName($priceTypeName)
            ->findOneOrCreate();
    }

    protected function getPriceProductStoreEntityWithDefaultDimension(
        DataSetInterface $dataSet,
        SpyPriceProduct $productPriceEntity
    ): SpyPriceProductStore {
        $priceProductStoreEntity = SpyPriceProductStoreQuery::create()
            ->filterByFkStore($dataSet[PriceProductDataSet::ID_STORE])
            ->filterByFkCurrency($dataSet[PriceProductDataSet::ID_CURRENCY])
            ->filterByFkPriceProduct($productPriceEntity->getPrimaryKey())
            ->joinPriceProductDefault()
            ->findOne();

        if (
            $priceProductStoreEntity
            && $priceProductStoreEntity->getGrossPrice() === (int)$dataSet[PriceProductDataSet::KEY_PRICE_GROSS]
            && $priceProductStoreEntity->getNetPrice() === (int)$dataSet[PriceProductDataSet::KEY_PRICE_NET]
            && $priceProductStoreEntity->getPriceDataChecksum() === $dataSet[PriceProductDataSet::KEY_PRICE_DATA_CHECKSUM]
        ) {
            return $priceProductStoreEntity;
        }

        $priceProductDefaultEntity = $this->getPriceProductDefaultEntity($priceProductStoreEntity);

        return (new SpyPriceProductStore())
            ->setFkStore($dataSet[PriceProductDataSet::ID_STORE])
            ->setFkCurrency($dataSet[PriceProductDataSet::ID_CURRENCY])
            ->setFkPriceProduct($productPriceEntity->getPrimaryKey())
            ->setGrossPrice((int)$dataSet[PriceProductDataSet::KEY_PRICE_GROSS])
            ->setNetPrice((int)$dataSet[PriceProductDataSet::KEY_PRICE_NET])
            ->setPriceData($dataSet[PriceProductDataSet::KEY_PRICE_DATA])
            ->setPriceDataChecksum($dataSet[PriceProductDataSet::KEY_PRICE_DATA_CHECKSUM])
            ->addPriceProductDefault($priceProductDefaultEntity);
    }

    protected function getPriceProductDefaultEntity(
        ?SpyPriceProductStore $priceProductStoreEntity
    ): SpyPriceProductDefault {
        if ($priceProductStoreEntity) {
            return $priceProductStoreEntity->getPriceProductDefaults()->getFirst();
        }

        return new SpyPriceProductDefault();
    }

    protected function savePriceProductDefault(SpyPriceProductStore $priceProductStoreEntity): void
    {
        $priceProductDefaultEntity = $priceProductStoreEntity->getPriceProductDefaults()->getFirst();
        $priceProductDefaultEntity->setFkPriceProductStore($priceProductStoreEntity->getIdPriceProductStore());

        if ($priceProductDefaultEntity->getModifiedColumns()) {
            $priceProductDefaultEntity->save();
        }
    }
}

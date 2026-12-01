<?php

/**
 * MIT License
 * For full license information, please view the LICENSE file that was distributed with this source code.
 */

namespace Spryker\Zed\PriceProductDataImport\Business;

use Spryker\Zed\DataImport\Business\DataImportBusinessFactory;
use Spryker\Zed\DataImport\Business\Model\DataImportStep\DataImportStepInterface;
use Spryker\Zed\PriceProductDataImport\Business\Model\PriceProductWriterStep;
use Spryker\Zed\PriceProductDataImport\Business\Model\Step\AbstractSkuToIdProductAbstractStep;
use Spryker\Zed\PriceProductDataImport\Business\Model\Step\ConcreteSkuToIdProductStep;
use Spryker\Zed\PriceProductDataImport\Business\Model\Step\CurrencyToIdCurrencyStep;
use Spryker\Zed\PriceProductDataImport\Business\Model\Step\PreparePriceDataStep;
use Spryker\Zed\PriceProductDataImport\Business\Model\Step\StoreToIdStoreStep;
use Spryker\Zed\PriceProductDataImport\Dependency\Facade\PriceProductDataImportToPriceProductFacadeInterface;
use Spryker\Zed\PriceProductDataImport\Dependency\Service\PriceProductDataImportToUtilEncodingServiceInterface;
use Spryker\Zed\PriceProductDataImport\PriceProductDataImportDependencyProvider;

/**
 * @method \Spryker\Zed\PriceProductDataImport\PriceProductDataImportConfig getConfig()
 * @method \Spryker\Zed\DataImport\Business\Model\DataSet\DataSetStepBrokerTransactionAware createTransactionAwareDataSetStepBroker($bulkSize = null)
 * @method \Spryker\Zed\DataImport\Business\Model\DataImporter getCsvDataImporterFromConfig(\Generated\Shared\Transfer\DataImporterConfigurationTransfer $dataImporterConfigurationTransfer)
 */
class PriceProductDataImportBusinessFactory extends DataImportBusinessFactory
{
    /**
     * @return \Spryker\Zed\DataImport\Business\Model\DataImporterInterface
     */
    public function createPriceProductDataImport()
    {
        $dataImporter = $this->getCsvDataImporterFromConfig($this->getConfig()->getPriceProductDataImporterConfiguration());

        $dataSetStepBroker = $this->createTransactionAwareDataSetStepBroker($this->getConfig()->getPriceProductDataImportBulkSize());
        $dataSetStepBroker->addStep($this->createAbstractSkuToIdProductAbstractStep());
        $dataSetStepBroker->addStep($this->createConcreteSkuToIdProductStep());
        $dataSetStepBroker->addStep($this->createStoreToIdStoreStep());
        $dataSetStepBroker->addStep($this->createCurrencyToIdCurrencyStep());
        $dataSetStepBroker->addStep($this->createPreparePriceDataStep());
        $dataSetStepBroker->addStep(new PriceProductWriterStep());

        $dataImporter->addDataSetStepBroker($dataSetStepBroker);

        return $dataImporter;
    }

    public function createAbstractSkuToIdProductAbstractStep(): DataImportStepInterface
    {
        return new AbstractSkuToIdProductAbstractStep();
    }

    public function createConcreteSkuToIdProductStep(): DataImportStepInterface
    {
        return new ConcreteSkuToIdProductStep();
    }

    public function createStoreToIdStoreStep(): DataImportStepInterface
    {
        return new StoreToIdStoreStep();
    }

    public function createCurrencyToIdCurrencyStep(): DataImportStepInterface
    {
        return new CurrencyToIdCurrencyStep();
    }

    public function createPreparePriceDataStep(): DataImportStepInterface
    {
        return new PreparePriceDataStep(
            $this->getPriceProductFacade(),
            $this->getUtilEncodingService(),
        );
    }

    public function getPriceProductFacade(): PriceProductDataImportToPriceProductFacadeInterface
    {
        return $this->getProvidedDependency(PriceProductDataImportDependencyProvider::FACADE_PRICE_PRODUCT);
    }

    public function getUtilEncodingService(): PriceProductDataImportToUtilEncodingServiceInterface
    {
        return $this->getProvidedDependency(PriceProductDataImportDependencyProvider::SERVICE_UTIL_ENCODING);
    }
}

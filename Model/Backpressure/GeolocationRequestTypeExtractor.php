<?php

declare(strict_types=1);

namespace MageSuite\GoogleApi\Model\Backpressure;

class GeolocationRequestTypeExtractor implements \Magento\Framework\App\Request\Backpressure\RequestTypeExtractorInterface
{
    public function __construct(
        protected \MageSuite\GoogleApi\Helper\Configuration $configuration,
        protected \Magento\Framework\App\DeploymentConfig $deploymentConfig
    ) {}

    public function extract(\Magento\Framework\App\RequestInterface $request, \Magento\Framework\App\ActionInterface $action): ?string
    {
        if (!$action instanceof \MageSuite\GoogleApi\Controller\Index\Geolocation || !$this->isEnforcementEnabled()) {
            return null;
        }

        return \MageSuite\GoogleApi\Model\Backpressure\GeolocationLimitConfigManager::REQUEST_TYPE_ID;
    }

    protected function isEnforcementEnabled(): bool
    {
        if (!$this->configuration->isGeolocationBackpressureEnabled()) {
            return false;
        }

        return !empty($this->deploymentConfig->get(\Magento\Framework\App\Backpressure\SlidingWindow\RequestLoggerInterface::CONFIG_PATH_BACKPRESSURE_LOGGER));
    }
}

<?php

declare(strict_types=1);

namespace MageSuite\GoogleApi\Model\Backpressure;

class GeolocationLimitConfigManager implements \Magento\Framework\App\Backpressure\SlidingWindow\LimitConfigManagerInterface
{
    public const REQUEST_TYPE_ID = 'googleapi-geolocation';

    public function __construct(
        protected \MageSuite\GoogleApi\Helper\Configuration $configuration,
        protected \Magento\Framework\App\Backpressure\SlidingWindow\LimitConfigFactory $limitConfigFactory
    ) {}

    public function readLimit(\Magento\Framework\App\Backpressure\ContextInterface $context): \Magento\Framework\App\Backpressure\SlidingWindow\LimitConfig
    {
        $limit = $context->getIdentityType() === \Magento\Framework\App\Backpressure\ContextInterface::IDENTITY_TYPE_IP
            ? $this->configuration->getGeolocationBackpressureGuestLimit()
            : $this->configuration->getGeolocationBackpressureLimit();

        return $this->limitConfigFactory->create(['limit' => $limit, 'period' => $this->configuration->getGeolocationBackpressurePeriod()]);
    }
}

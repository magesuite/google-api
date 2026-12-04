<?php

declare(strict_types=1);

namespace MageSuite\GoogleApi\Test\Integration\Model\Backpressure;

#[\Magento\TestFramework\Fixture\AppArea('frontend')]
class GeolocationBackpressureTest extends \PHPUnit\Framework\TestCase
{
    protected ?\Magento\TestFramework\ObjectManager $objectManager = null;

    protected function setUp(): void
    {
        $this->objectManager = \Magento\TestFramework\Helper\Bootstrap::getObjectManager();
    }

    #[\Magento\TestFramework\Fixture\Config('google/geolocation_backpressure/enabled', '1', 'store', 'default')]
    public function testGeolocationRequestIsRateLimited(): void
    {
        $extractor = $this->createExtractor('redis');

        $requestType = $extractor->extract($this->getRequest(), $this->objectManager->create(\MageSuite\GoogleApi\Controller\Index\Geolocation::class));

        $this->assertSame(\MageSuite\GoogleApi\Model\Backpressure\GeolocationLimitConfigManager::REQUEST_TYPE_ID, $requestType);
    }

    #[\Magento\TestFramework\Fixture\Config('google/geolocation_backpressure/enabled', '1', 'store', 'default')]
    public function testOtherRequestsAreNotRateLimited(): void
    {
        $extractor = $this->createExtractor('redis');

        $this->assertNull($extractor->extract($this->getRequest(), $this->objectManager->create(\Magento\Cms\Controller\Index\Index::class)));
    }

    #[\Magento\TestFramework\Fixture\Config('google/geolocation_backpressure/enabled', '0', 'store', 'default')]
    public function testGeolocationRequestIsNotRateLimitedWhenDisabled(): void
    {
        $extractor = $this->createExtractor('redis');

        $this->assertNull($extractor->extract($this->getRequest(), $this->objectManager->create(\MageSuite\GoogleApi\Controller\Index\Geolocation::class)));
    }

    #[\Magento\TestFramework\Fixture\Config('google/geolocation_backpressure/enabled', '1', 'store', 'default')]
    public function testGeolocationRequestIsNotRateLimitedWithoutBackpressureLogger(): void
    {
        $extractor = $this->createExtractor(null);

        $this->assertNull($extractor->extract($this->getRequest(), $this->objectManager->create(\MageSuite\GoogleApi\Controller\Index\Geolocation::class)));
    }

    #[
        \Magento\TestFramework\Fixture\Config('google/geolocation_backpressure/limit', '30', 'store', 'default'),
        \Magento\TestFramework\Fixture\Config('google/geolocation_backpressure/guest_limit', '7', 'store', 'default'),
        \Magento\TestFramework\Fixture\Config('google/geolocation_backpressure/period', '3600', 'store', 'default')
    ]
    public function testGuestAndCustomerLimitsAreReadFromConfiguration(): void
    {
        $limitConfigManager = $this->objectManager->get(\Magento\Framework\App\Backpressure\SlidingWindow\LimitConfigManagerInterface::class);

        $guestLimit = $limitConfigManager->readLimit($this->createContext(\Magento\Framework\App\Backpressure\ContextInterface::IDENTITY_TYPE_IP));
        $customerLimit = $limitConfigManager->readLimit($this->createContext(\Magento\Framework\App\Backpressure\ContextInterface::IDENTITY_TYPE_CUSTOMER));

        $this->assertSame([7, 3600], [$guestLimit->getLimit(), $guestLimit->getPeriod()]);
        $this->assertSame([30, 3600], [$customerLimit->getLimit(), $customerLimit->getPeriod()]);
    }

    protected function createExtractor(?string $backpressureLogger): \MageSuite\GoogleApi\Model\Backpressure\GeolocationRequestTypeExtractor
    {
        $deploymentConfig = $this->createMock(\Magento\Framework\App\DeploymentConfig::class);
        $deploymentConfig->method('get')->willReturnMap([[\Magento\Framework\App\Backpressure\SlidingWindow\RequestLoggerInterface::CONFIG_PATH_BACKPRESSURE_LOGGER, null, $backpressureLogger]]);

        return $this->objectManager->create(\MageSuite\GoogleApi\Model\Backpressure\GeolocationRequestTypeExtractor::class, ['deploymentConfig' => $deploymentConfig]);
    }

    protected function createContext(int $identityType): \Magento\Framework\App\Backpressure\ContextInterface
    {
        $context = $this->createMock(\Magento\Framework\App\Backpressure\ContextInterface::class);
        $context->method('getTypeId')->willReturn(\MageSuite\GoogleApi\Model\Backpressure\GeolocationLimitConfigManager::REQUEST_TYPE_ID);
        $context->method('getIdentityType')->willReturn($identityType);

        return $context;
    }

    protected function getRequest(): \Magento\Framework\App\RequestInterface
    {
        return $this->objectManager->get(\Magento\Framework\App\RequestInterface::class);
    }
}

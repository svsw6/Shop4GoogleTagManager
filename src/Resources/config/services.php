<?php declare(strict_types=1);

use GuzzleHttp\Client;
use Shop4GoogleTagManager\Controller\PurchaseTrackedController;
use Shop4GoogleTagManager\Controller\UserDataController;
use Shop4GoogleTagManager\Message\SendMissingPurchaseHandler;
use Shop4GoogleTagManager\Service\ConfigService;
use Shop4GoogleTagManager\Service\ConsentService;
use Shop4GoogleTagManager\Service\DataLayerService;
use Shop4GoogleTagManager\Service\Ecommerce\CartDataBuilder;
use Shop4GoogleTagManager\Service\Ecommerce\CartLineItemCollector;
use Shop4GoogleTagManager\Service\Ecommerce\ItemFactory;
use Shop4GoogleTagManager\Service\Ecommerce\LineItemMapper;
use Shop4GoogleTagManager\Service\Ecommerce\ManufacturerNameResolver;
use Shop4GoogleTagManager\Service\Ecommerce\OrderDataBuilder;
use Shop4GoogleTagManager\Service\Ecommerce\OrderLineItemCollector;
use Shop4GoogleTagManager\Service\Ecommerce\ProductCategoryPathResolver;
use Shop4GoogleTagManager\Service\Ecommerce\ProductDataBuilder;
use Shop4GoogleTagManager\Service\EnhancedConversionBuilder;
use Shop4GoogleTagManager\Service\GtmRenderContextFactory;
use Shop4GoogleTagManager\Service\MeasurementProtocol\ClientIdentityReader;
use Shop4GoogleTagManager\Service\MeasurementProtocol\MeasurementProtocolClient;
use Shop4GoogleTagManager\Service\MeasurementProtocol\OrderEventSender;
use Shop4GoogleTagManager\Service\MeasurementProtocol\OrderTrackingStore;
use Shop4GoogleTagManager\Service\PendingEventStore;
use Shop4GoogleTagManager\Subscriber\CartSubscriber;
use Shop4GoogleTagManager\Subscriber\CheckoutPageSubscriber;
use Shop4GoogleTagManager\Subscriber\CookieGroupSubscriber;
use Shop4GoogleTagManager\Subscriber\CustomerSubscriber;
use Shop4GoogleTagManager\Subscriber\FinishPageSubscriber;
use Shop4GoogleTagManager\Subscriber\OrderTrackingSubscriber;
use Shop4GoogleTagManager\Subscriber\PendingEventCookieSubscriber;
use Shop4GoogleTagManager\Subscriber\ProductPageSubscriber;
use Shop4GoogleTagManager\Subscriber\StorefrontRenderSubscriber;
use Shop4GoogleTagManager\Twig\GtmTwigExtension;
use Shopware\Core\Content\Category\Service\CategoryBreadcrumbBuilder;
use Shopware\Core\Checkout\Cart\Order\OrderConverter;
use Shopware\Core\System\SystemConfig\SystemConfigService;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;

use function Symfony\Component\DependencyInjection\Loader\Configurator\service;

return static function (ContainerConfigurator $container): void {
    $services = $container->services();

    $services->set(ConfigService::class)
        ->args([service(SystemConfigService::class)]);

    $services->set(ConsentService::class)
        ->args([service(ConfigService::class)]);

    $services->set(EnhancedConversionBuilder::class);

    $services->set(DataLayerService::class)
        ->args([
            service(ConfigService::class),
            service(EnhancedConversionBuilder::class),
        ]);

    $services->set(PendingEventStore::class)
        ->args([service('request_stack')]);

    $services->set(GtmRenderContextFactory::class)
        ->args([
            service(ConfigService::class),
            service(ConsentService::class),
            service(DataLayerService::class),
            service(PendingEventStore::class),
        ]);

    $services->set(ItemFactory::class);

    $services->set(CartLineItemCollector::class);

    $services->set(OrderLineItemCollector::class);

    $services->set(ManufacturerNameResolver::class)
        ->args([service('product_manufacturer.repository')])
        ->tag('kernel.reset', ['method' => 'reset']);

    $services->set(ProductCategoryPathResolver::class)
        ->args([
            service('product.repository'),
            service('category.repository'),
            service(CategoryBreadcrumbBuilder::class),
        ])
        ->tag('kernel.reset', ['method' => 'reset']);

    $services->set(LineItemMapper::class)
        ->args([
            service(ItemFactory::class),
            service(ManufacturerNameResolver::class),
            service(ProductCategoryPathResolver::class),
        ]);

    $services->set(ProductDataBuilder::class)
        ->args([service(ItemFactory::class)]);

    $services->set(CartDataBuilder::class)
        ->args([
            service(CartLineItemCollector::class),
            service(LineItemMapper::class),
        ]);

    $services->set(OrderDataBuilder::class)
        ->args([
            service(OrderLineItemCollector::class),
            service(LineItemMapper::class),
        ]);

    $services->set(GtmTwigExtension::class)
        ->args([
            service(ItemFactory::class),
            service(LineItemMapper::class),
        ])
        ->tag('twig.extension');

    $services->set('s4gtm.measurement_protocol.http_client', Client::class);

    $services->set(ClientIdentityReader::class)
        ->args([service(ConsentService::class)]);

    $services->set(OrderTrackingStore::class)
        ->args([service('order.repository')]);

    $services->set(MeasurementProtocolClient::class)
        ->args([
            service('s4gtm.measurement_protocol.http_client'),
            service('logger'),
        ]);

    $services->set(OrderEventSender::class)
        ->args([
            service(ConfigService::class),
            service(OrderTrackingStore::class),
            service(OrderDataBuilder::class),
            service(MeasurementProtocolClient::class),
            service(OrderConverter::class),
        ]);

    $services->set(SendMissingPurchaseHandler::class)
        ->args([service(OrderEventSender::class)])
        ->tag('messenger.message_handler');

    $services->set(UserDataController::class)
        ->public()
        ->args([
            service(ConfigService::class),
            service(ConsentService::class),
            service(DataLayerService::class),
            service(PendingEventStore::class),
        ]);

    $services->set(PurchaseTrackedController::class)
        ->public()
        ->args([service(OrderTrackingStore::class)]);

    $services->set(StorefrontRenderSubscriber::class)
        ->args([
            service(ConfigService::class),
            service(GtmRenderContextFactory::class),
            service('logger'),
        ])
        ->tag('kernel.event_subscriber');

    $services->set(CookieGroupSubscriber::class)
        ->args([service(ConfigService::class)])
        ->tag('kernel.event_subscriber');

    $services->set(ProductPageSubscriber::class)
        ->args([
            service(ConfigService::class),
            service('logger'),
            service(ProductDataBuilder::class),
        ])
        ->tag('kernel.event_subscriber');

    $services->set(CheckoutPageSubscriber::class)
        ->args([
            service(ConfigService::class),
            service('logger'),
            service(CartDataBuilder::class),
        ])
        ->tag('kernel.event_subscriber');

    $services->set(FinishPageSubscriber::class)
        ->args([
            service(ConfigService::class),
            service('logger'),
            service(OrderDataBuilder::class),
            service(EnhancedConversionBuilder::class),
            service(ConsentService::class),
        ])
        ->tag('kernel.event_subscriber');

    $services->set(CustomerSubscriber::class)
        ->args([
            service(ConfigService::class),
            service(PendingEventStore::class),
            service('logger'),
        ])
        ->tag('kernel.event_subscriber');

    $services->set(CartSubscriber::class)
        ->args([
            service(ConfigService::class),
            service(CartDataBuilder::class),
            service(PendingEventStore::class),
            service('request_stack'),
            service('logger'),
        ])
        ->tag('kernel.event_subscriber');

    $services->set(OrderTrackingSubscriber::class)
        ->args([
            service(ConfigService::class),
            service(ClientIdentityReader::class),
            service(OrderTrackingStore::class),
            service(OrderEventSender::class),
            service('messenger.default_bus'),
            service('request_stack'),
            service('logger'),
        ])
        ->tag('kernel.event_subscriber');

    $services->set(PendingEventCookieSubscriber::class)
        ->args([
            service(PendingEventStore::class),
            service(ConsentService::class),
        ])
        ->tag('kernel.event_subscriber');
};

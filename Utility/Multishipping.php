<?php declare(strict_types=1);

namespace Yireo\CheckoutTester2\Utility;

use Magento\Framework\Module\ModuleManagerInterface;
use Yireo\CheckoutTester2\Config\Config;

class Multishipping
{
    public const MODULE_NAME = 'Magento_Multishipping';

    private Config $config;
    private ModuleManagerInterface $moduleManager;

    public function __construct(
        Config $config,
        ModuleManagerInterface $moduleManager
    ) {
        $this->config = $config;
        $this->moduleManager = $moduleManager;
    }

    public function isAvailable(?int $storeId = null): bool
    {
        return $this->config->multishippingEnabled($storeId) && $this->moduleManager->isEnabled(self::MODULE_NAME);
    }
}

#!/bin/bash
# Enable Magento_Multishipping, needed by the multishipping tests of this module (never in production)
set -e

bin/magento module:enable Magento_Multishipping

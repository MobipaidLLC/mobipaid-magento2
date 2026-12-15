<?php

// phpcs:ignoreFile

namespace Mobipaid\Mobipaid\Test\Doubles;

use Magento\Framework\UrlInterface;

/** URL builder that encodes route parameters as path segments, like Magento. */
final class FakeUrl implements UrlInterface
{
 public function getUrl($routePath = null, $routeParams = null)
 {
  $path = 'https://shop.example/' . trim((string)$routePath, '/') . '/';
  foreach ((array)$routeParams as $key => $value) {
   if ('_' !== $key[0]) {
    $path .= rawurlencode((string)$key) . '/' . rawurlencode((string)$value) . '/';
   }
  }
  return $path;
 }
}

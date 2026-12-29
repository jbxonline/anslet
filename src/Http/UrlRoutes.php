<?php

namespace Anslet\Http;

use Illuminate\Routing\Route;
use Illuminate\Routing\RouteCollection;
use Illuminate\Routing\RouteCollectionInterface;

/**
 * Only the URL generator uses these lookups. Keep the router's collection live
 * and leave Laravel's missing-route resolver available to the host.
 */
final class UrlRoutes extends RouteCollection
{
    public function __construct(
        private readonly RouteCollectionInterface $registered,
        private readonly RootRedirect $root,
    ) {}

    public function getByName($name): ?Route
    {
        return $this->registered->getByName($name) ?? ($name === RootRedirect::NAME ? $this->root : null);
    }

    public function getByAction($action): ?Route
    {
        return $this->registered->getByAction($action);
    }
}

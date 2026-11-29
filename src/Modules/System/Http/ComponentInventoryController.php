<?php

declare(strict_types=1);

namespace Commerce\Modules\System\Http;

use Commerce\Core\Runtime\ComponentInventory;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class ComponentInventoryController extends AbstractController
{
    public function __construct(private readonly ComponentInventory $inventory)
    {
    }

    #[Route('/admin/system/information', name: 'admin_system_information', methods: ['GET'])]
    public function information(): Response
    {
        $response = $this->render('@storefront/admin/system/information.html.twig', ['inventory' => $this->inventory->collect()]);
        $response->headers->set('Cache-Control', 'private, no-store');

        return $response;
    }

    #[Route('/admin/system/components.json', name: 'admin_system_components', methods: ['GET'])]
    public function __invoke(): JsonResponse
    {
        return new JsonResponse($this->inventory->collect(), 200, ['Cache-Control' => 'private, no-store']);
    }
}

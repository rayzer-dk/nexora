<?php

declare(strict_types=1);

namespace Commerce\Modules\Admin\Http;

use Commerce\Modules\Admin\Application\AdminWorkspacePreferences;
use Commerce\Modules\Admin\Domain\AdminUser;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;

final class AdminWorkspaceController extends AbstractController
{
    #[Route('/admin/account/workspace', name: 'admin_account_workspace_save', methods: ['POST'])]
    public function save(Request $request, AdminWorkspacePreferences $preferences): JsonResponse
    {
        $headers = ['Cache-Control' => 'private, no-store'];
        $user = $this->getUser();
        if (!$user instanceof AdminUser || !$request->isXmlHttpRequest()
            || !$this->isCsrfTokenValid('admin_workspace', (string) $request->headers->get('X-CSRF-Token'))) {
            return new JsonResponse(['saved' => false], 403, $headers);
        }
        $raw = $request->getContent();
        if (strlen($raw) > 4096) {
            return new JsonResponse(['saved' => false], 413, $headers);
        }
        $data = json_decode($raw, true, 8);
        if (!is_array($data) || !is_string($data['name'] ?? null)
            || !array_key_exists('value', $data) || !AdminWorkspacePreferences::validName($data['name'])
            || ($data['value'] !== null && AdminWorkspacePreferences::normalize($data['name'], $data['value']) === null)) {
            return new JsonResponse(['saved' => false], 422, $headers);
        }
        try {
            $saved = $preferences->save($user->id, $data['name'], $data['value']);
        } catch (\Throwable) {
            $saved = false;
        }
        return new JsonResponse(['saved' => $saved], $saved ? 200 : 503, $headers);
    }
}

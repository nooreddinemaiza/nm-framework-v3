<?php

declare(strict_types=1);

namespace App\Controllers\Dashboard;

use App\Controllers\Concerns\RequiresSuperAdmin;
use App\Controllers\Controller;
use App\Seo\SitemapService;
use Core\Http\Request;
use Core\Http\Response;
use Core\Http\SessionInterface;
use Core\Security\CsrfTokenManager;
use Core\View\ViewFactory;
use InvalidArgumentException;

final class SeoFilesController extends Controller
{
    use RequiresSuperAdmin;

    public function __construct(
        private readonly ViewFactory $factory,
        private readonly SitemapService $seoFiles,
        private readonly SessionInterface $session,
    ) {
    }

    public function view(): Response
    {
        $user = $this->requireSuperAdmin();
        return new Response($this->factory->renderWithLayout('app', 'dashboard', [
            'title' => 'Fichiers SEO',
            'csrf_token' => (new CsrfTokenManager($this->session, self::TOKEN_NAME))->generateToken(),
            'user' => $user->toArray(),
            'navelements' => \App\Helpers\NavbarFactory::navbar($user),
            'admin_permissions' => $user->effectivePermissions('string'),
            'content_name' => 'dashboard.seo-files',
            'files' => $this->seoFiles->managedFileRows(),
            'available_files' => $this->seoFiles->availableManagedFiles(),
            'activeNavTab' => 'seo-files',
            'showHome' => true,
            'breadcrumbs' => [
                ['label' => 'Système', 'url' => '/dashboard/settings/application'],
                ['label' => 'Fichiers SEO'],
            ],
        ]));
    }

    public function content(Request $request): Response
    {
        $this->requireSuperAdmin();
        $filename = $request->query->getString('filename');

        try {
            return $this->jsonResponse([
                'success' => true,
                'data' => [
                    'filename' => $filename,
                    'content' => $this->seoFiles->managedFileContent($filename),
                ],
            ]);
        } catch (InvalidArgumentException $exception) {
            return $this->jsonResponse(['success' => false, 'message' => $exception->getMessage()], 422);
        }
    }

    public function create(Request $request): Response
    {
        return $this->mutate($request, function (string $filename, string $content): string {
            $this->seoFiles->createManagedFile($filename, $content);
            return 'Le fichier a été créé.';
        });
    }

    public function update(Request $request): Response
    {
        return $this->mutate($request, function (string $filename, string $content): string {
            $this->seoFiles->updateManagedFile($filename, $content);
            return 'Le fichier a été mis à jour.';
        });
    }

    public function delete(Request $request): Response
    {
        $this->requireSuperAdmin();
        $input = $request->json();
        $filename = $input['filename'] ?? null;
        if (!is_string($filename)) {
            return $this->jsonResponse(['success' => false, 'message' => 'Le nom du fichier est invalide.'], 422);
        }

        try {
            $this->seoFiles->deleteManagedFile($filename);
            return $this->jsonResponse(['success' => true, 'message' => 'Le fichier a été supprimé.']);
        } catch (InvalidArgumentException $exception) {
            return $this->jsonResponse(['success' => false, 'message' => $exception->getMessage()], 422);
        }
    }

    public function restore(Request $request): Response
    {
        $this->requireSuperAdmin();
        $filename = $request->json()['filename'] ?? null;
        if (!is_string($filename)) {
            return $this->jsonResponse(['success' => false, 'message' => 'Le nom du fichier est invalide.'], 422);
        }

        try {
            $this->seoFiles->restoreGeneratedFile($filename);
            return $this->jsonResponse(['success' => true, 'message' => 'La génération automatique a été restaurée.']);
        } catch (InvalidArgumentException $exception) {
            return $this->jsonResponse(['success' => false, 'message' => $exception->getMessage()], 422);
        }
    }

    private function mutate(Request $request, callable $operation): Response
    {
        $this->requireSuperAdmin();
        $input = $request->json();
        $filename = $input['filename'] ?? null;
        $content = $input['content'] ?? null;
        if (!is_string($filename) || !is_string($content)) {
            return $this->jsonResponse(['success' => false, 'message' => 'Le fichier et son contenu sont obligatoires.'], 422);
        }

        try {
            return $this->jsonResponse(['success' => true, 'message' => $operation($filename, $content)]);
        } catch (InvalidArgumentException $exception) {
            return $this->jsonResponse(['success' => false, 'message' => $exception->getMessage()], 422);
        }
    }
}

<?php

namespace App\Controller\Admin;

use EasyCorp\Bundle\EasyAdminBundle\Attribute\AdminRoute;
use App\Service\OpenLibrary\OpenLibraryImportService;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('ROLE_LIBRARIAN')]
final class OpenLibraryImportController extends AbstractController
{
    private const MAX_BATCH_SIZE = 50;
    private const MAX_BATCH_INPUT_LENGTH = 4000;

    #[AdminRoute(
        path: '/open-library/import',
        name: 'open_library_import',
        options: ['methods' => ['GET', 'POST']],
    )]
    public function index(Request $request, OpenLibraryImportService $importService): Response
    {
        $results = [];
        $batchInput = '';

        if ($request->isMethod('POST')) {
            $mode = $request->request->get('mode');
            if ($mode === 'preview') {
                if (!$this->isCsrfTokenValid('open_library_preview', (string) $request->request->get('_token'))) {
                    $this->addFlash('danger', 'Le formulaire a expiré. Veuillez réessayer.');

                    return $this->renderPage([], '', Response::HTTP_UNPROCESSABLE_ENTITY);
                }

                $batchInput = (string) $request->request->get('isbns', '');
                if (strlen($batchInput) > self::MAX_BATCH_INPUT_LENGTH) {
                    $this->addFlash('danger', 'Le formulaire est trop volumineux. Limite : 4 000 caractères.');

                    return $this->renderPage([], '', Response::HTTP_UNPROCESSABLE_ENTITY);
                }

                $inputs = preg_split('/[\r\n,;]+/', $batchInput, -1, PREG_SPLIT_NO_EMPTY) ?: [];
                $inputs = array_map('trim', $inputs);
                if (count($inputs) > self::MAX_BATCH_SIZE) {
                    $this->addFlash('danger', sprintf('Un lot ne peut pas dépasser %d ISBN.', self::MAX_BATCH_SIZE));

                    return $this->renderPage([], $batchInput, Response::HTTP_UNPROCESSABLE_ENTITY);
                }

                $results = $importService->previewBatch($inputs);
            } elseif ($mode === 'apply') {
                $isbn = (string) $request->request->get('isbn', '');
                if (!$this->isCsrfTokenValid('open_library_apply', (string) $request->request->get('_token'))) {
                    $this->addFlash('danger', 'Le formulaire de confirmation a expiré. Relancez l’aperçu.');

                    return $this->renderPage([], '', Response::HTTP_UNPROCESSABLE_ENTITY);
                }

                $fields = $request->request->all('fields');
                $existingWorkId = filter_var($request->request->get('existing_work_id'), FILTER_VALIDATE_INT);
                $existingWorkId = $existingWorkId !== false && $existingWorkId > 0 ? $existingWorkId : null;
                $createNewWork = $request->request->get('create_new_work') === '1';

                try {
                    $edition = $importService->apply(
                        $isbn,
                        is_array($fields) ? $fields : [],
                        $existingWorkId,
                        $createNewWork,
                    );
                    $this->addFlash('success', sprintf(
                        'L’édition « %s » a été enregistrée. Aucun exemplaire physique n’a été créé.',
                        $edition->getWork()->getTitle(),
                    ));
                    $results = [$importService->preview($isbn)];
                } catch (\DomainException $exception) {
                    $this->addFlash('danger', $exception->getMessage());

                    return $this->renderPage([], '');
                } catch (UniqueConstraintViolationException) {
                    $this->addFlash('danger', 'Cet ISBN vient d’être importé par un autre utilisateur. Rechargez la page.');

                    return $this->renderPage([], '');
                }
            }
        }

        return $this->renderPage($results, $batchInput);
    }

    /**
     * @param list<array<string, mixed>> $results
     */
    private function renderPage(array $results, string $batchInput, int $status = Response::HTTP_OK): Response
    {
        return $this->render('admin/open_library_import.html.twig', [
            'results' => $results,
            'batch_input' => $batchInput,
        ], new Response(status: $status));
    }
}

<?php

namespace App\Controller;

use App\Entity\Work;
use App\Enum\EditionFormat;
use App\Repository\BranchRepository;
use App\Repository\CopyRepository;
use App\Repository\WorkRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class CatalogueController extends AbstractController
{
    private const PAGE_SIZE = 12;

    #[Route('/', name: 'home', methods: ['GET'])]
    public function home(): Response
    {
        return $this->render('catalogue/home.html.twig');
    }

    #[Route('/catalogue', name: 'catalogue_index', methods: ['GET'])]
    public function index(
        Request $request,
        WorkRepository $workRepository,
        BranchRepository $branchRepository,
    ): Response {
        $searchValue = $request->query->get('q', '');
        $search = is_string($searchValue) ? mb_substr(trim($searchValue), 0, 100) : '';
        $formatParam = $request->query->get('format', '');
        $formatValue = is_string($formatParam) ? $formatParam : '';
        $format = $formatValue === '' ? null : EditionFormat::tryFrom($formatValue);
        $branchId = filter_var($request->query->get('branch'), FILTER_VALIDATE_INT);
        $branchId = $branchId !== false && $branchId > 0 ? $branchId : null;
        $availabilityParam = $request->query->get('availability', '');
        $availabilityValue = is_string($availabilityParam) ? $availabilityParam : '';
        $available = match ($availabilityValue) {
            'available' => true,
            'unavailable' => false,
            default => null,
        };
        $pageParam = filter_var($request->query->get('page', 1), FILTER_VALIDATE_INT);
        $page = max(1, min(100000, $pageParam === false ? 1 : $pageParam));

        $result = $workRepository->searchCatalogue(
            $search,
            $format,
            $branchId,
            $available,
            $page,
            self::PAGE_SIZE,
        );
        $lastPage = max(1, (int) ceil($result['total'] / self::PAGE_SIZE));
        if ($page > $lastPage) {
            $page = $lastPage;
            $result = $workRepository->searchCatalogue(
                $search,
                $format,
                $branchId,
                $available,
                $page,
                self::PAGE_SIZE,
            );
        }

        return $this->render('catalogue/index.html.twig', [
            'works' => $result['items'],
            'total' => $result['total'],
            'page' => $page,
            'last_page' => $lastPage,
            'page_size' => self::PAGE_SIZE,
            'search' => $search,
            'selected_format' => $format?->value ?? '',
            'selected_branch' => $branchId,
            'selected_availability' => $availabilityValue,
            'formats' => [
                EditionFormat::BOOK->value => 'Livre',
                EditionFormat::COMIC->value => 'Bande dessinée',
                EditionFormat::DVD->value => 'DVD',
            ],
            'branches' => $branchRepository->findBy([], ['name' => 'ASC']),
        ]);
    }

    #[Route('/catalogue/oeuvre/{id}', name: 'catalogue_show', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function show(
        int $id,
        WorkRepository $workRepository,
        CopyRepository $copyRepository,
        BranchRepository $branchRepository,
    ): Response {
        $work = $workRepository->find($id);
        if (!$work instanceof Work) {
            throw $this->createNotFoundException('Cette œuvre est introuvable.');
        }

        $editionIds = [];
        $totalCopies = [];
        foreach ($work->getEditions() as $edition) {
            if ($edition->getId() !== null) {
                $editionIds[] = $edition->getId();
            }
            foreach ($edition->getCopies() as $copy) {
                $branchKey = $copy->getBranch()->getId();
                if ($branchKey !== null) {
                    $totalCopies[$edition->getId()][$branchKey] = ($totalCopies[$edition->getId()][$branchKey] ?? 0) + 1;
                }
            }
        }

        $availableCopies = [];
        foreach ($copyRepository->findAvailableForEditions($editionIds) as $copy) {
            $editionKey = $copy->getEdition()->getId();
            $branchKey = $copy->getBranch()->getId();
            if ($editionKey !== null && $branchKey !== null) {
                $availableCopies[$editionKey][$branchKey] = ($availableCopies[$editionKey][$branchKey] ?? 0) + 1;
            }
        }

        return $this->render('catalogue/show.html.twig', [
            'work' => $work,
            'branches' => $branchRepository->findBy([], ['name' => 'ASC']),
            'total_copies' => $totalCopies,
            'available_copies' => $availableCopies,
        ]);
    }
}

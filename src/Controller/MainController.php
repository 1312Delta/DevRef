<?php

namespace App\Controller;

use App\Repository\ContentRepository;
use App\Repository\FavoriteRepository;
use App\Repository\LanguageRepository;
use App\Repository\SectionRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

class MainController extends AbstractController
{
    public function __construct(
        private LanguageRepository $languageRepository,
        private SectionRepository $sectionRepository,
        private ContentRepository $contentRepository,
        private FavoriteRepository $favoriteRepository
    ) {}

    #[Route('/', name: 'app_main')]
    public function index(Request $request): Response
    {
        // Get all active languages
        $languages = $this->languageRepository->findBy(
            ['is_active' => true],
            ['name' => 'ASC']
        );

        // Get selected language (from query param or first language)
        $selectedLanguageSlug = $request->query->get('language');
        $selectedLanguage = null;
        $sections = [];

        if ($selectedLanguageSlug) {
            $selectedLanguage = $this->languageRepository->findOneBy(['slug' => $selectedLanguageSlug]);
        } elseif (count($languages) > 0) {
            $selectedLanguage = $languages[0];
        }

        // Get sections for selected language
        if ($selectedLanguage) {
            $sections = $this->sectionRepository->findBy(
                ['language' => $selectedLanguage],
                ['sortOrder' => 'ASC']
            );
        }

        // Get selected section
        $selectedSectionSlug = $request->query->get('section');
        $selectedSection = null;
        $contents = [];

        if ($selectedSectionSlug && $selectedLanguage) {
            $selectedSection = $this->sectionRepository->findOneBy([
                'slug' => $selectedSectionSlug,
                'language' => $selectedLanguage
            ]);
            if ($selectedSection) {
                $contents = $this->contentRepository->findBy(
                    ['section' => $selectedSection],
                    ['sortOrder' => 'ASC']
                );
            }
        }

        // Get user favorites if logged in
        $favorites = [];
        if ($this->getUser()) {
            $favoriteEntities = $this->favoriteRepository->findBy(
                ['user' => $this->getUser()],
                ['id' => 'DESC']
            );
            $favorites = array_map(fn($fav) => $fav->getContent(), $favoriteEntities);
        }

        return $this->render('main/index.html.twig', [
            'languages' => $languages,
            'selectedLanguage' => $selectedLanguage,
            'sections' => $sections,
            'selectedSection' => $selectedSection,
            'contents' => $contents,
            'favorites' => $favorites,
        ]);
    }
}

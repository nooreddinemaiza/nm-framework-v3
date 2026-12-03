<?php

declare(strict_types=1);

namespace Core\View\Component;

/**
 * Pagination avec deux modes, choisis via l'attribut 'type' :
 *
 * - type="link" (défaut) : pagination classique, rendue côté serveur.
 *   Chaque page est un vrai <a href="..."> généré à partir de 'url' (motif
 *   sprintf, ex: '?page=%d'), 'currentPage' et 'lastPage'. Fonctionne sans
 *   JS, adapté à une liste paginée côté serveur (Eloquent/Doctrine paginator...).
 *
 *   <x-pagination
 *       :current-page="$posts->currentPage()"
 *       :last-page="$posts->lastPage()"
 *       :total="$posts->total()"
 *       :per-page="$posts->perPage()"
 *       url="/blog?page=%d"
 *       show-summary
 *   />
 *
 * - type="store" : pagination pilotée entièrement côté client par un store
 *   Alpine (Alpine.store(name)). Aucun rechargement de page : chaque clic
 *   appelle une méthode du store (ou met à jour sa page courante), et la
 *   liste de boutons de pages se recalcule de façon réactive à partir de ce
 *   que le store expose. Utile pour paginer un tableau/une liste déjà
 *   chargée en mémoire, ou synchronisée avec une requête fetch() par le
 *   store lui-même.
 *
 *   Convention (personnalisable via storePageKey / storeLastPageKey /
 *   storeGoToMethod / storeTotalKey / storePerPageKey) : le composant lit
 *   Alpine.store('table').currentPage / .lastPage / .total / .perPage, et
 *   appelle Alpine.store('table').goToPage(n) si cette méthode existe,
 *   sinon assigne directement .currentPage = n.
 *
 *   // Déclaration du store, par ex. dans un <script> global :
 *   document.addEventListener('alpine:init', () => {
 *       Alpine.store('table', {
 *           currentPage: 1,
 *           lastPage: 12,
 *           total: 118,
 *           perPage: 10,
 *           goToPage(n) {
 *               this.currentPage = n;
 *               // ... recharger les lignes du tableau pour la page n
 *           },
 *       });
 *   });
 *
 *   <x-pagination type="store" store="table" show-summary />
 *
 *   // Rendu "chips" gris + accent bleu + libellés texte au lieu d'icônes,
 *   // pour matcher un design existant plutôt que le thème indigo par défaut :
 *   <x-pagination
 *       type="store"
 *       store="activities"
 *       store-last-page-key="totalPages"
 *       store-total-key="totalItems"
 *       store-per-page-key="itemsPerPage"
 *       :show-first-last="false"
 *       show-summary
 *       color="blue"
 *       variant="chip"
 *       show-labels
 *   />
 *
 *   // Store avec des noms de propriétés différents :
 *   <x-pagination
 *       type="store"
 *       store="catalog"
 *       store-page-key="page"
 *       store-last-page-key="pageCount"
 *       store-go-to-method="setPage"
 *   />
 */
class Pagination extends Component
{
    protected function getViewName(): string
    {
        return 'components.pagination';
    }

    protected function getViewData(): array
    {
        return array_merge([
            'type' => 'link',      // link | store
            'currentPage' => 1,    // ignoré si type=store (piloté par le store Alpine)
            'lastPage' => 1,       // idem
            'perPage' => 15,
            'total' => 0,
            'url' => '?page=%d',
            'maxVisible' => 5,
            'showFirstLast' => true,
            'showPrevNext' => true,
            'showSummary' => false, // affiche "Affichage de X à Y sur Z résultats"

            'color' => 'indigo',     // indigo | blue | green | red | amber | slate — couleur de la page active
            'variant' => 'ghost',    // ghost (transparent, hover discret) | chip (fond gris permanent, comme une pastille)
            'showLabels' => false,   // true : "Précédent"/"Suivant"/"Première"/"Dernière" en texte plutôt qu'en icône

            // type=store uniquement :
            'store' => null,               // nom du store Alpine : Alpine.store(store)
            'storePageKey' => 'currentPage',
            'storeLastPageKey' => 'lastPage',
            'storeGoToMethod' => 'goToPage',
            'storeTotalKey' => 'total',
            'storePerPageKey' => 'perPage',

            'attributes' => [],
        ], $this->data);
    }
}
# Style « Étagère » — guide Tailwind CSS

Direction visuelle des vues publiques (catalogue, marques, catégories, tags, produit, panier).
Idée centrale : **un magasin de quartier**. Les produits sont posés sur des planches, les noms
sont des enseignes accrochées, les prix et les tags sont des étiquettes en carton.

À donner en contexte au début d'une nouvelle conversation, avec les fichiers Blade concernés.

---

## 1. Principes

1. **Une seule chose mémorable** : la planche épaisse (`border-b-[14px]`) sous chaque rangée de produits, et l'enseigne orange suspendue en tête de page.
2. **Ombres pleines, jamais floues** : relief par `shadow-[0_4px_0_#10302c]`, sans `blur`, sans `shadow-md`.
3. **Rayons petits** : `rounded-md` partout (pas de `rounded-3xl`, pas de dégradés décoratifs).
4. **Police condensée en gras** pour les titres, prix et noms ; texte courant lisible en largeur normale.
5. **Deux couleurs vives seulement** : orange (action, prix, enseigne) et vert sombre (structure). Le reste est menthe.
6. **Le sens ne repose jamais sur la couleur seule** : un état (tendance, sélectionné, remise) a aussi une forme, une position ou un mot.
7. **Pas d'animation d'entrée.** Seuls les retours d'action : `hover:-translate-y-0.5` ou `hover:-translate-y-1`.

---

## 2. Palette

Couleurs en valeurs arbitraires Tailwind (`bg-[#cfe8dc]`). Pas besoin de modifier `tailwind.config`.

| Rôle | Clair | Sombre |
|---|---|---|
| Fond de page | `#cfe8dc` | `#0c1c1a` |
| Texte et structure | `#10302c` | `#cfe8dc` |
| Panneau, carte | `#ffffff` | `#143632` |
| Fond de visuel produit | `#e4f3eb` | `#0c1c1a` ou `#143632` |
| Accent (action, prix, enseigne) | `#ff7a1a` | `#ff7a1a` |
| Planche et ombre pleine | `#10302c` | `#3a5f59` |
| Fil de l'enseigne | `#10302c` | `#8fb8ad` |
| Étiquette sombre (badge) | fond `#10302c`, texte `#cfe8dc` | fond `#cfe8dc`, texte `#0c1c1a` |

Texte posé sur l'orange : **toujours** `text-[#10302c]` (jamais blanc).

Focus clavier, à définir en variable PHP dans chaque vue :

```php
$focus = 'focus:outline-none focus-visible:ring-2 focus-visible:ring-[#ff7a1a] focus-visible:ring-offset-2 focus-visible:ring-offset-[#cfe8dc] dark:focus-visible:ring-offset-[#0c1c1a]';
```

Sur une carte blanche, remplacer l'offset par `ring-offset-white dark:ring-offset-[#143632]`.

---

## 3. Typographie

Famille unique : **Anybody** (Google Fonts, axe de largeur variable).

```html
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Anybody:wdth,wght@50..150,100..900&display=swap">
```

Le conteneur racine reçoit `[font-family:Anybody,ui-sans-serif,system-ui,sans-serif]`.
Les styles de vue restent exclusivement en classes Tailwind, sans bloc `<style>` ni classe CSS personnalisée.

| Usage | Classes |
|---|---|
| Titre d'enseigne (h1) | `text-4xl sm:text-7xl font-extrabold leading-none [font-stretch:80%]` |
| Titre de section (h2) | `text-3xl sm:text-4xl font-extrabold [font-stretch:80%]` |
| Titre de page produit | `text-4xl sm:text-5xl font-extrabold leading-[0.95] [font-stretch:75%]` |
| Nom dans une carte | `text-lg font-extrabold leading-[0.95] [font-stretch:75%] line-clamp-2` |
| Prix | `font-extrabold tabular-nums leading-none` |
| Texte courant | `text-base leading-7` (largeur normale, pas de `font-stretch`) |
| Petites infos | `text-sm`, avec `font-bold` si c'est un libellé |

Règles : pas de capitales espacées, pas d'étiquettes « surtitre » au-dessus des titres, `tabular-nums` sur tous les chiffres.
Les noms longs reçoivent toujours `break-words`.

---

## 4. Gabarit de page

```html
<main class="min-h-screen bg-[#cfe8dc] text-[#10302c] antialiased dark:bg-[#0c1c1a] dark:text-[#cfe8dc] [font-family:Anybody,ui-sans-serif,system-ui,sans-serif]">
    <div class="mx-auto max-w-7xl px-4 pb-24 pt-6 sm:px-6 lg:px-8">
        <!-- fil d'Ariane : text-sm, liens `underline underline-offset-4`, séparateur « / » aria-hidden -->
        <!-- en-tête avec enseigne -->
        <!-- sections espacées de mt-16 -->
    </div>
</main>
```

Fil d'Ariane :

```html
<nav class="flex flex-wrap items-center gap-x-2 text-sm" aria-label="Fil d’Ariane">
    <a class="rounded underline underline-offset-4 {focus}" href="/">Accueil</a>
    <span aria-hidden="true">/</span>
    <span class="font-bold" aria-current="page">Page courante</span>
</nav>
```

---

## 5. Composants

### 5.1 Enseigne (h1)

Panneau orange suspendu par deux fils, légèrement penché.

```html
<div class="origin-top rotate-[-1.2deg] w-fit max-w-full">
    <div class="flex justify-between px-8" aria-hidden="true">
        <span class="h-12 w-px bg-[#10302c] dark:bg-[#8fb8ad]"></span>
        <span class="h-12 w-px bg-[#10302c] dark:bg-[#8fb8ad]"></span>
    </div>
    <h1 class="break-words rounded-xl bg-[#ff7a1a] px-6 py-4 text-4xl font-extrabold leading-none text-[#10302c] shadow-[0_6px_0_#10302c] [font-stretch:80%] dark:shadow-[0_6px_0_#3a5f59] sm:px-8 sm:text-7xl">Titre</h1>
</div>
```

### 5.2 Planche et rangée de produits

La rangée défile horizontalement ; la planche s'étend sur toute la largeur du contenu.

```html
<div class="-mx-4 overflow-x-auto pb-3 [scrollbar-width:thin] sm:mx-0" role="region" tabindex="0" aria-label="Produits, rangée 1">
    <div class="w-max min-w-full border-b-[14px] border-[#10302c] px-4 dark:border-[#3a5f59] sm:px-0">
        <ul class="flex items-end gap-3">
            <li class="w-44 shrink-0 sm:w-52"><!-- carte produit --></li>
        </ul>
    </div>
</div>
```

Rangées : **5 produits** par étagère (`array_chunk($items, 5)`), 4 pour les « livres » (catégories, marques). Entre deux rangées : `space-y-10`.
Un `<ul>` par rangée ; chaque région `role="region"` a un `aria-label` unique.

### 5.3 Livre (marque ou catégorie posée sur l'étagère)

```html
<li class="w-52 shrink-0 sm:w-60">
    <a class="flex min-h-44 flex-col justify-between rounded-t-md p-4 transition hover:-translate-y-1 {tone} {focus}" href="…">
        <span class="text-sm font-bold">Catégorie</span>
        <span class="mt-6 block break-words text-3xl font-extrabold leading-none [font-stretch:70%]">Nom</span>
    </a>
</li>
```

`{tone}` : catégories `bg-[#ff7a1a] text-[#10302c]` ; marques `bg-[#10302c] text-[#cfe8dc] dark:bg-[#cfe8dc] dark:text-[#0c1c1a]`.
Les « livres » sont à `rounded-t-md` (le bas repose sur la planche).

### 5.4 Tranche verticale (nom en marge d'une étagère)

```html
<h2 class="[writing-mode:vertical-rl] rotate-180 [font-stretch:62%] self-stretch break-words rounded-lg bg-[#10302c] px-2 py-4 text-4xl font-extrabold leading-none text-[#cfe8dc] dark:bg-[#cfe8dc] dark:text-[#0c1c1a] sm:px-3 sm:text-5xl">Nom</h2>
```

Mise en page : `grid grid-cols-[auto_minmax(0,1fr)] gap-4 sm:gap-6` (tranche à gauche, rangée à droite).

### 5.5 Étiquette à trou (tag, lien tendance, entrée de liste)

```html
<a class="relative inline-flex min-h-11 items-center rounded-md bg-white py-2 pl-10 pr-5 font-bold shadow-[0_3px_0_#10302c] transition hover:-translate-y-0.5
          dark:bg-[#cfe8dc] dark:text-[#0c1c1a] dark:shadow-[0_3px_0_#3a5f59]
          before:absolute before:left-3.5 before:top-1/2 before:h-3 before:w-3 before:-translate-y-1/2 before:rounded-full before:bg-[#cfe8dc] before:ring-2 before:ring-[#10302c] dark:before:bg-[#0c1c1a]
          {focus}">Libellé</a>
```

Le « trou » est un pseudo-élément dont la couleur de fond reprend celle de la page.
Version petite (tags) : `min-h-9 py-1.5 pl-9 pr-4 text-sm`, trou `h-2.5 w-2.5 left-3`.

### 5.6 Boutons

```php
$btnPrimary = 'inline-flex min-h-11 items-center justify-center gap-2 rounded-md bg-[#ff7a1a] px-5 text-sm font-bold text-[#10302c] shadow-[0_4px_0_#10302c] transition hover:-translate-y-0.5 dark:shadow-[0_4px_0_#3a5f59] ' . $focus;
$btnSoft    = 'inline-flex min-h-11 items-center justify-center gap-2 rounded-md bg-white px-5 text-sm font-bold text-[#10302c] shadow-[0_4px_0_#10302c] transition hover:-translate-y-0.5 dark:bg-[#cfe8dc] dark:text-[#0c1c1a] dark:shadow-[0_4px_0_#3a5f59] ' . $focus;
```

Hauteur minimale tactile : `min-h-11`. Bouton désactivé : `disabled:opacity-50 disabled:cursor-not-allowed disabled:hover:translate-y-0`.

### 5.7 Plaque de prix

```php
$pricePlate = 'inline-block rounded-md bg-[#ff7a1a] px-4 py-2 text-4xl font-extrabold tabular-nums leading-none text-[#10302c] shadow-[0_4px_0_#10302c] [font-stretch:80%] dark:shadow-[0_4px_0_#3a5f59]';
```

Dans une carte : version compacte `rounded bg-[#ff7a1a] px-2 py-1 text-sm font-extrabold`. L'ancien prix est barré et en `opacity-75`.
Remise : badge sombre `−X %` à côté du prix, et pastille ronde orange sur la carte (`ring-2 ring-[#10302c] rotate-6`).

### 5.8 Badge sombre

```html
<span class="rounded-md bg-[#10302c] px-2.5 py-1 text-xs font-bold text-[#cfe8dc] dark:bg-[#cfe8dc] dark:text-[#0c1c1a]">Produit</span>
```

### 5.9 Panneau (contenu à lire)

```php
$panel = 'rounded-md bg-white p-6 shadow-[0_6px_0_#10302c] dark:bg-[#143632] dark:shadow-[0_6px_0_#3a5f59] sm:p-8';
```

Listes clé-valeur : `<dl class="divide-y-2 divide-dashed divide-[#10302c]/25 dark:divide-[#cfe8dc]/25">`, libellés `text-xs font-bold opacity-75`.

### 5.10 Étiquette suspendue (carte d'achat)

Un fil de 40 px (`h-10 w-px`) au-dessus d'un `$panel`, avec un trou en pseudo-élément :
`relative pt-10 before:absolute before:left-1/2 before:top-3 before:h-3.5 before:w-3.5 before:-translate-x-1/2 before:rounded-full before:bg-[#cfe8dc] before:ring-2 before:ring-[#10302c] dark:before:bg-[#0c1c1a]`.
Sur grand écran : `lg:sticky lg:top-6`.

### 5.11 Visuel sur planche (page produit)

```html
<div class="overflow-hidden rounded-t-xl border-b-[14px] border-[#10302c] bg-[#e4f3eb] dark:border-[#3a5f59] dark:bg-[#143632]">…</div>
```

Miniatures : étiquettes `h-16 w-16 rounded-md shadow-[0_3px_0_#10302c] opacity-60`, la sélectionnée (`aria-pressed="true"`) passe à `opacity-100 -translate-y-0.5 ring-2 ring-[#ff7a1a]`.

### 5.12 Navigation collante (ancres)

```html
<nav class="sticky top-0 z-20 -mx-4 bg-[#cfe8dc]/95 px-4 py-3 backdrop-blur dark:bg-[#0c1c1a]/95 sm:-mx-6 sm:px-6 lg:-mx-8 lg:px-8">
    <ul class="flex gap-2 overflow-x-auto pb-1 [scrollbar-width:none]">
        <li class="shrink-0"><a class="inline-flex min-h-9 items-center border-b-4 border-[#10302c] bg-white px-3 text-sm font-bold transition hover:bg-[#ff7a1a] dark:border-[#3a5f59] dark:bg-[#cfe8dc] dark:text-[#0c1c1a] {focus}">Nom</a></li>
    </ul>
</nav>
```

### 5.12b Pagination

Boutons `$pagerLink` = même style que `$btnSoft`, avec `rel="prev"` / `rel="next"`. Entre eux : « Page **N** sur M » en `text-sm`.

### 5.13 État vide

```html
<div class="rounded-2xl border-4 border-dashed border-[#10302c] px-6 py-16 text-center dark:border-[#3a5f59]">
    <p class="text-3xl font-extrabold [font-stretch:80%]">Phrase d'invitation</p>
    <p class="mx-auto mt-2 max-w-sm">Explication courte.</p>
    <a class="mt-6 … {btnPrimary}">Action</a>
</div>
```

Texte d'état vide : dire quoi faire, jamais d'excuse.

---

## 6. Carte produit

`<article data-product-card>` carrée (`aspect-square`), `rounded-md bg-white p-4 shadow-[0_4px_0_#10302c] hover:-translate-y-1`, en sombre `bg-[#143632]` et ombre `#3a5f59`.
Contenu de haut en bas : type et marque (`text-xs`), nom condensé (`line-clamp-2`), image `object-contain`, puis pied avec la plaque de prix et le bouton d'aperçu.
Le lien du titre couvre toute la carte avec `after:absolute after:inset-0`. Le bouton d'aperçu est `relative z-10` pour rester cliquable.
Les largeurs dans une rangée sont `w-44 sm:w-52`.

### Modale d'aperçu (`<dialog>`)

- Ne doit **jamais** dépasser de l'écran : `m-auto box-border max-h-[calc(100dvh-3rem)] w-[calc(100vw-2rem)] max-w-3xl overflow-y-auto overflow-x-hidden overscroll-contain`.
- Tous les enfants de grille : `min-w-0`; textes : `break-words`.
- Deux colonnes dès `sm:` ; l'image repose sur une planche (`border-b-[14px]`).
- **Le bloc « Ajouter au panier » est épinglé** en bas de la colonne de droite : `sticky bottom-0 z-10 … bg-[#cfe8dc] dark:bg-[#143632]`, pour rester visible quelle que soit la longueur de la description. Il est affiché seulement s'il y a un prix et que ce n'est pas un service.
- Fond de la modale : `bg-[#cfe8dc] dark:bg-[#143632]`, ombre `shadow-[0_8px_0_#10302c]`, `backdrop:bg-[#0c1c1a]/70`.

---

## 7. Panier

**Bloc d'ajout** (`data-sales-product`) : cadre `rounded-md border-2 border-dashed border-[#10302c] p-4`; champ quantité `border-2 border-[#10302c] bg-white font-bold tabular-nums` (en sombre `bg-[#cfe8dc] text-[#0c1c1a]`); bouton `data-cart-add` en orange avec ombre pleine.

**Volet du panier** (`data-sales-cart`) : `aside` à droite, `border-l-[14px] border-[#10302c]` (la planche), fond menthe, titre condensé, sous-total sur plaque orange (`<output data-cart-total>`), boutons « Passer commande » (orange) et « Vider le panier » (blanc, état désactivé géré).
Les lignes d'articles sont générées par le JS (`data-cart-items`) : leur gabarit doit être aligné séparément.

---

## 8. Règles à ne pas casser

**Données et JavaScript** — conserver à l'identique les attributs `data-*` (`data-product-card`, `data-product-modal`, `data-product-modal-open`, `data-product-modal-close`, `data-product-slide`, `data-product-thumb`, `data-product-share`, `data-share-feedback`, `data-sales-product`, `data-product-quantity`, `data-cart-*`), les `id`, les `aria-*` et les `@include`.
Ne pas toucher à la logique PHP (SEO, JSON-LD, canonical, formatage des prix, remises, pagination).

**Accessibilité** — focus visible partout (`$focus`), `min-h-11` sur les cibles tactiles, `aria-current="page"` dans les fils d'Ariane, texte alternatif sur les images, pas d'information portée par la couleur seule (ex. tendance : fond rose + mot « tendance » en `sr-only`).

**Mode sombre** — chaque classe de couleur a sa variante `dark:`. Ne jamais compter sur un seul thème.

**Responsive** — pas de débordement horizontal de la page ; seules les rangées de produits défilent. Gouttières `px-4 sm:px-6 lg:px-8`.

**Interdits** — `shadow-md/lg/xl`, `rounded-3xl`, dégradés décoratifs, animations d'entrée en cascade, texte blanc sur orange, capitales espacées, numérotation décorative.

---

## 9. Vues déjà converties

| Vue | Fichier |
|---|---|
| Accueil | `storage/templates/views/public/catalog/home.view.php` |
| Boutique et résultats | `storage/templates/views/public/catalog/storefront.view.php`, `storefront-results.view.php` |
| Liste et détail des marques / catégories | `storage/templates/views/public/catalog/references.view.php`, `reference.view.php` |
| Liste et détail des tags | `storage/templates/views/public/catalog/tags.view.php`, `tag.view.php` |
| Page produit | `storage/templates/views/public/catalog/product.view.php` |
| Commande et suivi de commande | `storage/templates/views/public/catalog/checkout.view.php`, `order-lookup.view.php` |
| Navigation du site | `storage/templates/partials/site-nav.view.php` |
| Pied de page partagé | `storage/templates/partials/site-footer.view.php` |
| Carte, ajout au panier et volet du panier | `storage/templates/partials/public/product-card.view.php`, `product-cart.view.php`, `cart-drawer.view.php` |
| Lignes du panier générées en JavaScript | `public/assets/js/sales/sales-cart.js`, `sales-checkout.js` |

## 10. Reste à faire

- Factoriser les classes Tailwind répétées en composants de vue pour l'enseigne, la planche et l'étiquette.
- Vérifier visuellement les vues à chaque largeur mobile et tablette lors d'un test navigateur HTTPS fonctionnel.

---

## 11. Message type pour reprendre dans une nouvelle conversation

> Applique le style « Étagère » décrit dans `style-etagere.md` à cette vue. Utilise uniquement des classes Tailwind pour le style. Garde la logique PHP, les `@include` et les attributs `data-*` / `aria-*` à l'identique. Mode clair et sombre avec les classes `dark:`. Joins le fichier de la vue.
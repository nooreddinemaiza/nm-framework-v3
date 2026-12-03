# Style « Revue » : guide Tailwind CSS (version 2)

Pour une boutique qui publie des articles et émet des devis. Idée : **un magazine bien mis en page** pour lire, **un document net** pour les devis.
Indépendant d'« Étagère » : ne pas mélanger les deux. Ce guide remplace « Correspondance ».

La version se choisit dans **Tableau de bord → Gestion de l’application → Version des vues publiques**. Elle s’applique aux vues publiques de l’application hôte et des services indépendants qui utilisent le layout public commun. « Étagère » reste la version 1; le tableau de bord et l’assistant d’installation ne changent pas de thème.

## Principes
1. Fond blanc, beaucoup d'air, séparations par filets fins.
2. Pas d'ombre, pas de dégradé, pas d'animation d'entrée. Angles `rounded`.
3. Serif pour les titres et la lecture, sans-serif pour l'interface, les prix et les tableaux.
4. Une seule couleur d'accent, le rouge brique : action principale, citation, statut.
5. Pas de rose, violet ni bleu.

## Couleurs
| Rôle | Clair | Sombre |
|---|---|---|
| Fond | `#ffffff` | `#141412` |
| Texte | `#1a1a18` | `#eeeee8` |
| Surface | `#f4f4f1` | `#1e1e1b` |
| Filet | `#deded8` | `#34342f` |
| Texte secondaire | `#5c5c57` | `#aeaea6` |
| Accent en texte | `#a8321a` | `#f08a62` |
| Bouton principal (texte blanc) | `#a8321a`, survol `#872713` | identique |

## Typographie
```html
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Instrument+Sans:wght@400;500;600;700&family=Newsreader:ital,opsz,wght@0,6..72,400;0,6..72,500;1,6..72,400&display=swap">
```
Interface : `[font-family:'Instrument_Sans',system-ui,sans-serif]`. Titres et articles : `[font-family:Newsreader,Georgia,serif]`.
Montants : toujours `tabular-nums`.

## Classes communes
- Focus : `focus:outline-none focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-4 focus-visible:outline-current`
- Bouton principal : `inline-flex min-h-11 items-center justify-center rounded px-5 text-sm font-semibold transition-colors focus:outline-none focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-4 focus-visible:outline-current bg-[#a8321a] text-white hover:bg-[#872713]`
- Bouton secondaire : `inline-flex min-h-11 items-center justify-center rounded px-5 text-sm font-semibold transition-colors focus:outline-none focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-4 focus-visible:outline-current border border-current hover:bg-[#f4f4f1] dark:hover:bg-[#1e1e1b]`

## Pages
**Boutique.** Grille `grid gap-8 sm:grid-cols-2 lg:grid-cols-3`, sans cadre autour des cartes : visuel `aspect-[4/3]`, nom et prix sur une ligne, disponibilité, bouton. Un article sans prix affiche « Sur devis » et « Demander un devis ».

**Article.** Colonne `max-w-[65ch]`, texte `text-lg leading-8` en serif, citation entre deux filets, encadré final menant à la boutique ou au devis. Liste d'articles : image, titre serif, résumé, temps de lecture.

**Devis.** Feuille `max-w-3xl rounded border p-5 sm:p-10`, numéro, dates, statut écrit en toutes lettres, `<table>` dans un conteneur `overflow-x-auto`, totaux HT, TVA et TTC alignés à droite. Les montants viennent du PHP, jamais recalculés dans la vue. Ajouter les mentions de votre entreprise.

**Demande de devis et formulaires.** Une colonne, libellé au-dessus, champ `min-h-11 w-full rounded border bg-transparent px-3`, erreurs écrites sous le champ avec `aria-describedby`.

**Panier.** Volet latéral à filet gauche, une ligne par article, sous-total en gras, un seul bouton principal.

## À conserver
Logique PHP, `@include`, `id`, attributs `data-*` et `aria-*`. Chaque couleur a sa variante `dark:`. Le thème global ne doit pas remplacer indistinctement les couleurs des classes `bg-*` et `text-*` : les vues les utilisent en paires pour garantir le contraste. Aucun débordement horizontal de page.
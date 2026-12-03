<?php

declare(strict_types=1);

namespace Core\QrCode\Renderer;

use Core\QrCode\Matrix\QrMatrix;

/**
 * Contrat commun à tous les moteurs de rendu. Ajouter un nouveau format de
 * sortie (WebP, PDF vectoriel, terminal ANSI couleur...) revient à créer
 * une classe qui l'implémente — le reste du système (encodage, matrice,
 * masquage) n'a pas besoin de changer. C'est ce qui rend le système
 * évolutif : la génération de la matrice est totalement découplée de sa
 * représentation visuelle.
 */
interface RendererInterface
{
    /** @return string Contenu du rendu (SVG/texte : chaîne UTF-8 ; PNG : octets binaires). */
    public function render(QrMatrix $matrix, RenderOptions $options): string;
}
<?php

declare(strict_types=1);

namespace Core\View\Component;

/**
 * Alerte avec contenu piloté par slots plutôt que par des props ad-hoc
 * (l'ancien $TitleContent/$message/$components disparaît au profit de
 * <x-slot:title>, du slot par défaut, et de <x-slot:actions>).
 *
 * Usage simple (tout en props, pour un message court) :
 *   <x-alert variant="success" title="Enregistré">
 *       Les modifications ont bien été sauvegardées.
 *   </x-alert>
 *
 * Usage riche (titre et contenu via slots, actions, icône custom) :
 *   <x-alert variant="danger" appearance="solid" :dismissible="true">
 *       <x-slot:title>Suppression impossible</x-slot:title>
 *       <p>Ce compte a encore <strong>3 commandes</strong> en cours.</p>
 *       <x-slot:actions>
 *           <x-button label="Voir les commandes" href="/orders" class="text-xs" />
 *       </x-slot:actions>
 *   </x-alert>
 *
 * <x-slot:components> reste supporté comme alternative au slot par défaut
 * (nom historique du composant) :
 *   <x-alert :passed="$emailVerified" variant="warning">
 *       <x-slot:components>
 *           Votre e-mail n'est pas vérifié...
 *       </x-slot:components>
 *   </x-alert>
 *
 * 'message' (prop courte OU <x-slot:message> pour du contenu riche) et le
 * contenu enfant (slot par défaut / <x-slot:components>) sont deux canaux
 * INDÉPENDANTS qui s'affichent ENSEMBLE, jamais l'un à la place de l'autre
 * — comme dans la version d'origine : le message sert de texte descriptif,
 * le contenu enfant porte un formulaire/bouton affiché juste après :
 *   <x-alert variant="danger" :dismissible="false" :passed="!$auth2fa"
 *       title="Désactiver la double authentification"
 *       message="La désactivation supprimera toutes les méthodes 2FA associées à votre compte.">
 *       <div class="flex items-center gap-4">
 *           <x-checkbox name="confirm2fa_desactivation" label="Confirmer ?" />
 *           <x-button label="Désactiver" type="submit" />
 *       </div>
 *   </x-alert>
 *
 * Icône désactivée ou personnalisée :
 *   <x-alert variant="info" :icon="false">...</x-alert>
 *   <x-alert variant="info"><x-slot:icon><svg>...</svg></x-slot:icon>...</x-alert>
 *
 * Disparition automatique après 4s :
 *   <x-alert variant="success" :autoDismiss="4000">Copié dans le presse-papiers.</x-alert>
 */
class Alert extends Component
{
    protected function getViewName(): string
    {
        return 'components.alert';
    }

    protected function getViewData(): array
    {
        $data = $this->data;

        $data['variant'] = $data['variant'] ?? 'info';         // info | success | warning | danger
        $data['appearance'] = $data['appearance'] ?? 'soft';   // soft | solid | outline
        $data['title'] = $data['title'] ?? '';                 // alternative courte à <x-slot:title>
        $data['message'] = $data['message'] ?? '';              // alternative courte au slot par défaut (string, ou array de lignes pour compat ascendante)
        $data['dismissible'] = $data['dismissible'] ?? true;
        $data['autoDismiss'] = $data['autoDismiss'] ?? null;    // ms, ex: 4000
        $data['icon'] = $data['icon'] ?? true;                  // true: icône par défaut du variant | false: aucune | string: HTML custom
        $data['attributes'] = $data['attributes'] ?? [];

        return $data;
    }
}
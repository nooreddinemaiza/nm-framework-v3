<?php
declare(strict_types=1);

namespace Core\View\Component;

/**
 * Upload de fichier(s) — gère par défaut son propre état (files[], preview,
 * validation taille/extension) pour une soumission via <form> classique.
 *
 * Pour brancher un store Alpine (upload immédiat au lieu d'une soumission
 * de formulaire), utilisez 'onFileSelect' : une expression Alpine exécutée
 * juste après la sélection (clic ou glisser-déposer), dans le même scope
 * x-data que le composant — $store, $refs, etc. y sont donc disponibles
 * normalement. Un helper reset() est fourni pour vider la sélection après
 * l'upload, comme le ferait un $event.target.value = '' sur un <input> brut :
 *
 *   <x-file-upload
 *       name="defaultMedia"
 *       label="Choisir une image"
 *       accept="image/jpeg,image/png,image/webp"
 *       :preview="false"
 *       :compact="true"
 *       onFileSelect="if ($refs.input.files[0]) { $store.conversationApp.uploadDefaultMedia($refs.input.files[0]); reset(); }"
 *   />
 *
 * 'currentImageSrc' fait de l'aperçu "image actuelle" une valeur réactive
 * plutôt qu'un rendu serveur figé : passez une expression Alpine (pas une
 * URL) qui lit la valeur depuis un store. Dès que le store change (ex:
 * après un upload réussi), l'image affichée se met à jour sans rechargement
 * de page — contrairement à 'currentImage', fixé au moment du rendu PHP.
 * Les deux sont combinables : si l'expression du store ne renvoie rien
 * (store pas encore hydraté), 'currentImage' sert de repli :
 *
 *   <x-file-upload
 *       name="defaultMedia"
 *       currentImageSrc="$store.conversationApp.defaultMediaUrl"
 *       :currentImage="$user['default_media_url'] ?? ''"
 *       onFileSelect="$store.conversationApp.uploadDefaultMedia($refs.input.files[0]); reset();"
 *   />
 */
class FileUpload extends Component
{
    protected function getViewName(): string
    {
        return 'components.file-upload';
    }

    protected function getViewData(): array
    {
        $data = array_merge([
            'name' => '',
            'id' => null,               // null (pas '') pour permettre le repli sur $name
            'multiple' => false,
            'accept' => '*/*',
            'required' => false,
            'disabled' => false,
            'maxSize' => null,
            'allowedExtensions' => [],
            'error' => null,
            'label' => 'Choisir un fichier',
            'multipleLabel' => 'Choisir des fichiers',
            'attributes' => [],
            'preview' => true,
            'currentImage' => null,
            'currentImageSrc' => null, // expression Alpine réactive (ex: '$store.conversationApp.defaultMediaUrl') ; prioritaire sur currentImage, repli dessus si vide
            'compact' => false,
            'onFileSelect' => '', // expression Alpine exécutée après sélection/drop (ex: appel à un store)
        ], $this->data);

        // id: repli sur name, sinon identifiant généré, pour un <label for> valide
        if ($data['id'] === null || $data['id'] === '') {
            $data['id'] = $data['name'] !== '' ? $data['name'] : uniqid('file-upload-');
        }

        // Normalise les extensions ('jpg', 'JPG', '.jpg' -> '.jpg')
        $data['allowedExtensions'] = array_values(array_unique(array_map(
            static fn(string $ext): string => '.' . strtolower(ltrim($ext, '.')),
            $data['allowedExtensions']
        )));

        if ($data['maxSize'] !== null) {
            $data['maxSize'] = (float) $data['maxSize'];
        }

        return $data;
    }
}
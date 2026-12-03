<?php

declare(strict_types=1);

namespace Core\Exceptions\Http;

use Core\Exceptions\InputErrorException;

final class UnprocessableEntityException extends InputErrorException
{
    /**
     * @param array<string, list<string>> $errors Erreurs par champ (ex: ['email' => ['Champ requis']]).
     */
    public function __construct(
        array $errors = [],
        string $message = 'Les données envoyées sont invalides.',
    ) {
        if ($message === 'Les données envoyées sont invalides.' && $errors !== []) {
            $details = [];
            foreach ($errors as $field => $messages) {
                foreach ((array) $messages as $fieldMessage) {
                    if (is_scalar($fieldMessage)) {
                        $details[] = $field . ' : ' . $fieldMessage;
                    }
                }
            }
            if ($details !== []) {
                $message = implode(' ', $details);
            }
        }
        parent::__construct($message, $errors, 422);
    }

    /**
     * @return array<string, list<string>>
     */
    public function getErrors(): array
    {
        return $this->errors;
    }
}

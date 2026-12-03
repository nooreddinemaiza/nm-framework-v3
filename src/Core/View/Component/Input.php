<?php
declare(strict_types=1);

namespace Core\View\Component;

class Input extends Component
{
    protected function getViewName(): string
    {
        return 'components.input';
    }

    protected function getViewData(): array
    {
        return array_merge([
            'type' => 'text',
            'name' => '',
            'id' => null,
            'value' => '',
            'label' => '',
            'placeholder' => '',
            'error' => '',
            'help' => '',
            'disabled' => false,
            'required' => false,
            'attributes' => [],
        ], $this->data);
    }

    public function value(mixed $value): static
    {
        $this->data['value'] = $value;
        return $this;
    }

    public function label(string $label): static
    {
        $this->data['label'] = $label;
        return $this;
    }

    public function error(string $error): static
    {
        $this->data['error'] = $error;
        return $this;
    }

    public function required(bool $required = true): static
    {
        $this->data['required'] = $required;
        return $this;
    }

    public function disabled(bool $disabled = true): static
    {
        $this->data['disabled'] = $disabled;
        return $this;
    }
}
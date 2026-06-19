<?php

namespace App\Exceptions;

use RuntimeException;

class TechnicianInstallException extends RuntimeException
{
    /**
     * @param  array<int, array<string, mixed>>  $summary
     * @param  array<string, mixed>  $context
     */
    public function __construct(
        string $message,
        public readonly ?string $failedStep = null,
        public readonly array $summary = [],
        public readonly array $context = [],
    ) {
        parent::__construct($message);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'success'     => false,
            'message'     => $this->getMessage(),
            'failed_step' => $this->failedStep,
            'summary'     => $this->summary,
            'context'     => $this->context,
        ];
    }
}

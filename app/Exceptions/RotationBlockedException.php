<?php

namespace App\Exceptions;

// Création de campagne bloquée par une règle de rotation (la liste des violations est conservée)
class RotationBlockedException extends BusinessRuleException
{
    public function __construct(public readonly array $violations)
    {
        parent::__construct(
            'Création bloquée par une règle de rotation : '
            .implode(' | ', array_column($violations, 'message'))
            .' Une dérogation motivée du responsable est possible.'
        );
    }
}

<?php

namespace App\Exceptions;

use RuntimeException;

// Une règle métier a été violée (message lisible par l'utilisateur)
class BusinessRuleException extends RuntimeException {}

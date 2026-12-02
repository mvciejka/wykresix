<?php

namespace App\Security;

use App\Entity\PomiarCisnienia;
use App\Entity\PomiarTetna;
use App\Entity\Przypomnienie;
use App\Entity\Udostepnienie;
use Doctrine\ORM\Mapping\ClassMetadata;
use Doctrine\ORM\Query\Filter\SQLFilter;

final class AccountDataFilter extends SQLFilter
{
    public static function ownerField(string $class): ?string
    {
        return match ($class) {
            PomiarCisnienia::class, PomiarTetna::class, Przypomnienie::class => 'uzytkownik_id',
            Udostepnienie::class => 'wlasciciel_id',
            default => null,
        };
    }

    public function addFilterConstraint(ClassMetadata $targetEntity, string $targetTableAlias): string
    {
        $field = self::ownerField($targetEntity->getName());
        if ($field === null) {
            return '';
        }

        // Deny reads unless the current request explicitly establishes an owner.
        if (!$this->hasParameter('user_id')) {
            return '1 = 0';
        }

        return $targetTableAlias.'.'.$targetEntity->getColumnName($field).' = '.$this->getParameter('user_id');
    }
}

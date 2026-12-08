<?php
namespace App\Service;
use Symfony\Component\HttpFoundation\Request;
final class FiltryPomiarow
{
    public function read(Request $r,string $kind): array
    {
        $groups=$kind==='tetno'?['pulse']:['sys','dia'];
        $f=[]; $errors=[];
        foreach (['from','to'] as $k) {
            $f[$k]=$r->query->getString($k);
            if ($f[$k]==='') continue;
            $d=\DateTime::createFromFormat('!Y-m-d',$f[$k]);
            if (!$d || $d->format('Y-m-d')!==$f[$k]) $errors[]='Nieprawidłowa data.';
        }
        if ($f['from'] && $f['to'] && $f['from']>$f['to']) $errors[]='Data od nie może być późniejsza niż data do.';
        foreach ($groups as $g) {
            foreach (['Min','Max'] as $s) {
                $k=$g.$s; $f[$k]=$r->query->getString($k);
                if ($f[$k]!=='' && filter_var($f[$k],FILTER_VALIDATE_INT,['options'=>['min_range'=>0,'max_range'=>300]])===false) $errors[]='Podaj liczbę całkowitą od 0 do 300.';
            }
            if ($f[$g.'Min']!=='' && $f[$g.'Max']!=='' && (int)$f[$g.'Min']>(int)$f[$g.'Max']) $errors[]='Minimum nie może przekraczać maksimum.';
        }
        return [$f,array_unique($errors)];
    }
}

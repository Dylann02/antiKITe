<?php

declare(strict_types=1);

namespace App\Api\V1;

final class CommandePresenterV1
{
    /**
     * @param array{id:int,date_commande:string,statut:string,total:float} $commande
     * @return array{id:int,date:string,status:string,total:float}
     */
    public static function presenter(array $commande): array
    {
        return [
            'id' => $commande['id'],
            'date' => $commande['date_commande'],
            'status' => $commande['statut'],
            'total' => $commande['total'],
        ];
    }
}

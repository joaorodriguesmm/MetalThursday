<?php

declare(strict_types=1);

/**
 * Limites HTTP próprios do chat, incluindo a sincronização periódica.
 */
return [
    'limites_pedidos_http' => [
        'leituras_por_minuto' => (int) env('CHAT_LEITURAS_POR_MINUTO', 120),
        'escritas_por_minuto' => (int) env('CHAT_ESCRITAS_POR_MINUTO', 30),
        'estado_por_minuto' => (int) env('CHAT_ESTADO_POR_MINUTO', 60),
    ],
];

<?php

declare(strict_types=1);

namespace Receso\Dominio;

/**
 * Maquina de estados del pedido. Aqui vive, en un solo lugar, la regla de
 * que estado puede seguir a cual y quien puede provocarlo.
 */
enum EstadoPedido: string
{
    case PendientePago = 'PENDIENTE_PAGO';
    case PagoFallido = 'PAGO_FALLIDO';
    case Pagado = 'PAGADO';
    case Rechazado = 'RECHAZADO';
    case Cancelado = 'CANCELADO';
    case Aceptado = 'ACEPTADO';
    case EnPreparacion = 'EN_PREPARACION';
    case Listo = 'LISTO';
    case EnCamino = 'EN_CAMINO';
    case Entregado = 'ENTREGADO';

    /** @return list<self> */
    public function siguientes(): array
    {
        return match ($this) {
            self::PendientePago => [self::Pagado, self::PagoFallido, self::Cancelado],
            self::PagoFallido => [self::PendientePago, self::Cancelado],
            self::Pagado => [self::Aceptado, self::Rechazado],
            self::Aceptado => [self::EnPreparacion],
            self::EnPreparacion => [self::Listo],
            self::Listo => [self::EnCamino],
            self::EnCamino => [self::Entregado],
            self::Entregado, self::Rechazado, self::Cancelado => [],
        };
    }

    public function puedePasarA(self $nuevo): bool
    {
        return in_array($nuevo, $this->siguientes(), true);
    }

    /**
     * Roles que pueden llevar un pedido a este estado desde la API.
     * Vacio = nadie: PAGADO y PAGO_FALLIDO solo los pone el webhook.
     *
     * @return list<Rol>
     */
    public function loPone(): array
    {
        return match ($this) {
            self::Aceptado, self::EnPreparacion, self::Listo => [Rol::Restaurante],
            self::Rechazado => [Rol::Restaurante, Rol::Admin],
            self::Cancelado => [Rol::Cliente],
            self::Entregado => [Rol::Admin],
            self::PendientePago, self::EnCamino, self::Pagado, self::PagoFallido => [],
        };
    }

    public function esFinal(): bool
    {
        return $this->siguientes() === [];
    }
}

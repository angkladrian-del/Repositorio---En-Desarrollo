<?php
/**
 * 01-DanYMon-Enterprise/src-samples/controllers/ventas_transaccion_sample.php
 * Muestra Arquitectónica: Descuento y Reintegro Atómico de Stock (Anti-Race Conditions)
 *
 * Patrón implementado:
 * - Transacción ACID con bloqueo pesimista `SELECT ... FOR UPDATE`
 * - Validación de suficiencia de existencias antes de confirmar la venta
 * - Rollback automático ante fallos de concurrencia
 */

namespace DanYMon\Architecture\Controllers;

class InventoryTransactionSample
{
    public static function registrarSalidaAtomica(\mysqli $conn, int $idProducto, int $cantidad, string $motivo): array
    {
        if ($idProducto <= 0 || $cantidad <= 0) {
            return ['ok' => false, 'mensaje' => 'Parámetros inválidos.'];
        }

        $conn->begin_transaction();
        try {
            // 1. Bloqueo pesimista de la fila del producto
            $stmtLock = $conn->prepare('SELECT stock FROM productos WHERE id_producto = ? FOR UPDATE');
            $stmtLock->bind_param('i', $idProducto);
            $stmtLock->execute();
            $res = $stmtLock->get_result();
            $row = $res ? $res->fetch_assoc() : null;
            $stmtLock->close();

            if (!$row) {
                throw new \RuntimeException('Producto no encontrado.');
            }

            $stockActual = intval($row['stock']);
            if ($stockActual < $cantidad) {
                throw new \RuntimeException('Stock insuficiente para completar la operación.');
            }

            // 2. Descuento condicional atómico
            $stmtUpd = $conn->prepare(
                'UPDATE productos SET stock = stock - ?, unidades_vendidas = unidades_vendidas + ? WHERE id_producto = ? AND stock >= ?'
            );
            $stmtUpd->bind_param('iiii', $cantidad, $cantidad, $idProducto, $cantidad);
            $stmtUpd->execute();
            $affected = $stmtUpd->affected_rows;
            $stmtUpd->close();

            if ($affected === 0) {
                throw new \RuntimeException('Conflicto de concurrencia detectado.');
            }

            // 3. Registro en bitácora Kardex dentro de la misma transacción
            $stmtKardex = $conn->prepare(
                "INSERT INTO kardex_movimientos (id_producto, tipo_movimiento, cantidad, motivo) VALUES (?, 'salida', ?, ?)"
            );
            $stmtKardex->bind_param('iis', $idProducto, $cantidad, $motivo);
            $stmtKardex->execute();
            $stmtKardex->close();

            $conn->commit();
            return ['ok' => true, 'mensaje' => 'Movimiento registrado de forma atómica.'];
        } catch (\Throwable $e) {
            $conn->rollback();
            return ['ok' => false, 'mensaje' => $e->getMessage()];
        }
    }
}

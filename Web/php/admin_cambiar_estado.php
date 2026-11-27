<?php
// El administrador puede gestionar el pedido sin depender del celular.
header("Content-Type: application/json; charset=utf-8");
require_once __DIR__ . "/verificar_admin.php";
require_once __DIR__ . "/conexion.php";
function responderEstado($ok, $mensaje, $http = 200) {
    http_response_code($http);
    echo json_encode(["exito" => $ok, "mensaje" => $mensaje], JSON_UNESCAPED_UNICODE);
    exit;
}
if ($_SERVER["REQUEST_METHOD"] !== "POST") responderEstado(false,"Método no permitido",405);
$datos = json_decode(file_get_contents("php://input"), true);
if (!is_array($datos)) responderEstado(false,"Datos incorrectos",400);
$id = filter_var($datos["id_pedido"] ?? null, FILTER_VALIDATE_INT);
$nuevo = trim((string)($datos["estatus_pedido"] ?? ""));
$motivo = trim((string)($datos["motivo_cancelacion"] ?? ""));
$idRepartidor = filter_var($datos["id_repartidor"] ?? null, FILTER_VALIDATE_INT);
if (!$id || !in_array($nuevo,["Pendiente","En preparación","En Camino","Cancelado","Entregado"],true)) {
    responderEstado(false,"Pedido o estado no válido",400);
}
if ($nuevo === "Cancelado" && ($motivo === "" || mb_strlen($motivo, "UTF-8") > 255)) {
    responderEstado(false,"Escribe un motivo de cancelación (máximo 255 caracteres)",400);
}
try {
    $conexion->beginTransaction();
    $consulta = $conexion->prepare("SELECT estatus_pedido, id_repartidor FROM pedidos WHERE id_pedido = ? FOR UPDATE");
    $consulta->execute([$id]);
    $pedido = $consulta->fetch(PDO::FETCH_ASSOC);
    if (!$pedido) { $conexion->rollBack(); responderEstado(false,"Pedido no encontrado",404); }
    $anterior = $pedido["estatus_pedido"] === "En camino" ? "En Camino" : $pedido["estatus_pedido"];
    $transiciones = [
        "Pendiente" => ["En preparación", "En Camino", "Cancelado"],
        "En preparación" => ["Pendiente", "En Camino", "Cancelado"],
        "En Camino" => ["Entregado"]
    ];
    if (!in_array($nuevo, $transiciones[$anterior] ?? [], true)) {
        $conexion->rollBack(); responderEstado(false,"No se puede hacer ese cambio de estado",409);
    }
    $repartidorFinal = $pedido["id_repartidor"];
    if ($nuevo === "En Camino") {
        // Un pedido solo puede ser aceptado por un repartidor. Evita conflictos con Android.
        if ($repartidorFinal !== null) {
            $conexion->rollBack(); responderEstado(false,"Este pedido ya tiene un repartidor asignado",409);
        }
        if (!$idRepartidor) {
            $conexion->rollBack(); responderEstado(false,"Selecciona un repartidor activo",400);
        }
        $consultaRep = $conexion->prepare("SELECT id_repartidor FROM repartidores WHERE id_repartidor=? AND activo=1");
        $consultaRep->execute([$idRepartidor]);
        if (!$consultaRep->fetch()) { $conexion->rollBack(); responderEstado(false,"El repartidor no está disponible",409); }
        $repartidorFinal = $idRepartidor;
    }
    if ($nuevo === "Entregado" && $repartidorFinal === null) {
        $conexion->rollBack(); responderEstado(false,"El pedido necesita un repartidor asignado",409);
    }
    if ($nuevo === "Cancelado") {
        $consulta = $conexion->prepare("SELECT id_producto, cantidad FROM detalles_pedidos WHERE id_pedido=?");
        $consulta->execute([$id]);
        $productos = $consulta->fetchAll(PDO::FETCH_ASSOC);
        if (!$productos) throw new RuntimeException("Pedido sin detalle de productos");
        // Devolver el inventario una sola vez: cancelación desde estado pendiente o preparación.
        $devolver = $conexion->prepare("UPDATE productos SET stock_disponible=stock_disponible+:cantidad, salidas=GREATEST(0,salidas-:salidas), estatus=CASE WHEN estatus='Agotado' THEN 'Disponible' ELSE estatus END WHERE id_producto=:producto");
        foreach ($productos as $producto) {
            $cantidad = (int)$producto["cantidad"];
            if ($cantidad < 1) throw new RuntimeException("Cantidad incorrecta");
            $devolver->execute([":cantidad"=>$cantidad, ":salidas"=>$cantidad, ":producto"=>$producto["id_producto"]]);
            if ($devolver->rowCount() !== 1) throw new RuntimeException("No se pudo devolver un producto al inventario");
        }
    }
    $actualizar = $conexion->prepare("UPDATE pedidos SET estatus_pedido=?, id_repartidor=?, motivo_cancelacion=? WHERE id_pedido=?");
    $actualizar->execute([$nuevo, $repartidorFinal, $nuevo === "Cancelado" ? $motivo : null, $id]);
    $conexion->commit();
    responderEstado(true,"Estado actualizado a " . $nuevo);
} catch (Throwable $e) {
    if ($conexion->inTransaction()) $conexion->rollBack();
    error_log($e->getMessage());
    responderEstado(false,"No fue posible actualizar el pedido",500);
}

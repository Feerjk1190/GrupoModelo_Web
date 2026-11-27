<?php
header("Content-Type: application/json; charset=utf-8");
header("Cache-Control: no-store");
session_start();
function finalizarTicket($ok,$mensaje,$extra=[],$http=200){
    http_response_code($http);
    echo json_encode(array_merge(["exito"=>$ok,"mensaje"=>$mensaje],$extra),JSON_UNESCAPED_UNICODE);exit;
}
if(empty($_SESSION["id_usuario"])) finalizarTicket(false,"Debes iniciar sesión",[],401);
$id=filter_input(INPUT_GET,"id",FILTER_VALIDATE_INT);
if(!$id || $id<1) finalizarTicket(false,"Pedido inválido",[],400);
require_once __DIR__."/conexion.php";
try {
    $q=$conexion->prepare("SELECT id_pedido,cliente,telefono,direccion,codigo_postal,referencias,fecha_pedido,total,estatus_pedido FROM pedidos WHERE id_pedido=? AND id_usuario=?");
    $q->execute([$id,(int)$_SESSION["id_usuario"]]);$pedido=$q->fetch(PDO::FETCH_ASSOC);
    if(!$pedido) finalizarTicket(false,"Pedido no encontrado",[],404);
    $q=$conexion->prepare("SELECT p.nombre,p.presentacion,d.cantidad,d.precio_unitario,d.subtotal FROM detalles_pedidos d JOIN productos p ON d.id_producto=p.id_producto WHERE d.id_pedido=? ORDER BY d.id_detalle");
    $q->execute([$id]);$productos=$q->fetchAll(PDO::FETCH_ASSOC);
    $subtotal=0;foreach($productos as $item) $subtotal+=(int)round((float)$item["subtotal"]*100);
    // El importe del envío está incluido en el total guardado, no en los detalles.
    // Esto permite conservar intacta la estructura actual de la base de datos.
    $envio=max(0,(int)round((float)$pedido["total"]*100)-$subtotal)/100;
    finalizarTicket(true,"Comprobante encontrado",["pedido"=>$pedido,"productos"=>$productos,
        "subtotal_productos"=>$subtotal/100,"costo_envio"=>$envio]);
} catch(Throwable $e){error_log($e->getMessage());finalizarTicket(false,"No se pudo generar el comprobante",[],500);}

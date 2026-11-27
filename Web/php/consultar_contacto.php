<?php
// Consulta SOLO los mensajes de la cuenta iniciada.
header('Content-Type: application/json; charset=utf-8');
if (session_status() === PHP_SESSION_NONE) session_start();
require_once __DIR__ . '/conexion.php';
if (!isset($_SESSION['id_usuario'])) {
    http_response_code(401);
    echo json_encode(['exito'=>false, 'mensaje'=>'Debes iniciar sesión.']);
    exit;
}
$idUsuario = (int)$_SESSION['id_usuario'];
try {
    $q = $conexion->prepare('SELECT id_mensaje, mensaje, fecha_envio, respuesta_admin, fecha_respuesta FROM mensajes_contacto WHERE id_usuario=? ORDER BY fecha_envio, id_mensaje');
    $q->execute([$idUsuario]);
    $contactos = $q->fetchAll();
    $historial = [];
    $ids = [];
    foreach ($contactos as $c) {
        $ids[] = (int)$c['id_mensaje'];
        $historial[] = ['id_chat'=>-(int)$c['id_mensaje']*2, 'remitente'=>'cliente', 'texto'=>$c['mensaje'], 'fecha_envio'=>$c['fecha_envio']];
        if (!empty($c['respuesta_admin'])) {
            $historial[] = ['id_chat'=>-(int)$c['id_mensaje']*2-1, 'remitente'=>'admin', 'texto'=>$c['respuesta_admin'], 'fecha_envio'=>$c['fecha_respuesta'] ?: $c['fecha_envio']];
        }
    }
    $restantes = null;
    if ($ids) {
        $marcas = implode(',', array_fill(0, count($ids), '?'));
        $q = $conexion->prepare("SELECT id_chat, remitente, texto, fecha_envio FROM mensajes_chat WHERE id_mensaje IN ($marcas) AND fecha_visible<=NOW()");
        $q->execute($ids);
        foreach ($q->fetchAll() as $fila) $historial[] = $fila;
        $q = $conexion->prepare("SELECT GREATEST(0, TIMESTAMPDIFF(SECOND, NOW(), MIN(fecha_visible))) FROM mensajes_chat WHERE id_mensaje IN ($marcas) AND remitente='sistema' AND fecha_visible>NOW()");
        $q->execute($ids);
        $r = $q->fetchColumn();
        $restantes = ($r === false || $r === null) ? null : (int)$r;
    }
    usort($historial, fn($a, $b) => strcmp($a['fecha_envio'], $b['fecha_envio']) ?: ($a['id_chat'] <=> $b['id_chat']));
    echo json_encode(['exito'=>true, 'historial'=>$historial, 'segundos_restantes'=>$restantes], JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
    error_log('consultar_contacto: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['exito'=>false, 'mensaje'=>'Error al leer los mensajes. Revisa el SQL.']);
}

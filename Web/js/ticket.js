const monedaTicket = n => Number(n).toLocaleString("es-MX",{style:"currency",currency:"MXN"});
const mensaje=document.getElementById("mensajeTicket");
const body=document.getElementById("datosTicket");
const lista=document.getElementById("listaTicket");
const dl=document.getElementById("identificacionTicket");
const boton=document.getElementById("btnImprimir");
const descarga=document.getElementById("btnDescargar");
const id=Number(new URLSearchParams(location.search).get("id"));
function campo(t,v){const dt=document.createElement("dt"),dd=document.createElement("dd");dt.textContent=t;dd.textContent=v||"—";dl.append(dt,dd);}
async function cargarTicket(){
 if(!Number.isInteger(id)||id<1){mensaje.textContent="El número de orden es incorrecto";return;}
 try{
 const res=await fetch("../php/ticket_pedido.php?id="+id,{credentials:"same-origin",cache:"no-store"});
 const data=await res.json();if(!res.ok||!data.exito)throw new Error(data.mensaje||"No se pudo cargar el ticket");
 const p=data.pedido;
 campo("Orden", "#"+p.id_pedido);campo("Fecha",p.fecha_pedido);campo("Estado",p.estatus_pedido);
 campo("Cliente",p.cliente);campo("Teléfono",p.telefono);campo("Dirección",p.direccion);
 campo("Código postal",p.codigo_postal);campo("Referencias",p.referencias);
 for(const item of data.productos){const tr=document.createElement("tr");
 for(const value of [item.nombre+" — "+item.presentacion,item.cantidad,monedaTicket(item.precio_unitario),monedaTicket(item.subtotal)]){
 const td=document.createElement("td");td.textContent=value;tr.appendChild(td);}
 lista.appendChild(tr);
 }
 document.getElementById("subtotalTicket").textContent=monedaTicket(data.subtotal_productos);
 document.getElementById("envioTicket").textContent=monedaTicket(data.costo_envio);
 document.getElementById("totalTicket").textContent=monedaTicket(p.total);
 body.hidden=false;mensaje.hidden=true;boton.disabled=false;descarga.disabled=false;
 }catch(e){mensaje.textContent=e.message;}
}
boton.addEventListener("click",()=>window.print());
descarga.addEventListener("click",async()=>{
 let logoData = "";
 try {
     const response = await fetch("../img/logo.png");
     if (response.ok) {
         const blob = await response.blob();
         logoData = await new Promise(resolve=>{
             const fr = new FileReader(); fr.onload=()=>resolve(fr.result); fr.onerror=()=>resolve("");fr.readAsDataURL(blob);
         });
     }
 } catch(e) { /* El ticket textual se guarda de todos modos. */ }
 const clon=document.getElementById("ticket").cloneNode(true);
 if (logoData) clon.querySelector("img").src=logoData;
 clon.querySelector("#mensajeTicket").remove();
 clon.querySelector("#datosTicket").hidden=false;

 const html="<!DOCTYPE html><html lang=es><head><meta charset=utf-8><title>Ticket de orden #"+id+"</title><style>body{font:14px Arial;margin:30px}table{width:100%;border-collapse:collapse}td,th{padding:8px;border-bottom:1px solid #ccc}dl{display:grid;grid-template-columns:150px 1fr}dd{margin:0}.ticket-totales{margin-top:24px}</style></head><body>"+clon.outerHTML+"</body></html>";
 const url=URL.createObjectURL(new Blob([html],{type:"text/html;charset=utf-8"}));
 const a=document.createElement("a");a.href=url;a.download="GrupoModelo_Ticket_"+id+".html";a.click();setTimeout(()=>URL.revokeObjectURL(url),1000);
});
cargarTicket();

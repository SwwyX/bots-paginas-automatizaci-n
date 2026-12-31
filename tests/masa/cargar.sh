#!/usr/bin/env bash
# Tienda enorme al azar. Uso: [NOMBRE=masa] [PUERTO=8800] LAB=carpeta tests/masa/cargar.sh [pedidos] [productos] [semilla]. Queda servida en ese puerto.
set -euo pipefail; cd "$(dirname "$0")/../.."; export LAB="${LAB:-$PWD/.lab}"; L=tests/lab/lab.sh; N="${NOMBRE:-masa}"; P="${PUERTO:-8800}"; M="$LAB/$N"; mkdir -p "$M"; D="$LAB/sitios/$N"
$L bd; python3 -I tests/masa/generar.py "$M" "${1:-300000}" "${2:-20000}" "${3:-7}" & G=$!
[ ! -f "$LAB/web-$N.pid" ] || { pkill -P "$(cat "$LAB/web-$N.pid")" || true; kill "$(cat "$LAB/web-$N.pid")" || true; }
{ $L sitio "$N" "$P" woo; mkdir -p "$D/wp-content/mu-plugins"; cp tests/lab/mu-lab.php "$D/wp-content/mu-plugins/"; cp -r plugin/lynoiz-bots "$D/wp-content/plugins/"; php tests/lab/tienda.php "$D"; }
wait $G
q(){ mariadb --local-infile=1 --socket="$LAB/bd.sock" -uroot lab_$N -e "SET unique_checks=0,foreign_key_checks=0,sql_mode=''; $1"; }
c(){ q "LOAD DATA LOCAL INFILE '$M/$1.tsv' INTO TABLE wp_$2 CHARACTER SET utf8mb4 ($3)"; }
q "UPDATE wp_options SET option_value='America/Santiago' WHERE option_name='timezone_string'"
c posts posts 'ID,post_author,post_date,post_date_gmt,post_modified,post_modified_gmt,post_title,post_excerpt,post_content,post_status,comment_status,ping_status,post_name,post_type,to_ping,pinged,post_content_filtered'
c postmeta postmeta 'post_id,meta_key,meta_value'
c lookup wc_product_meta_lookup 'product_id,sku,`virtual`,downloadable,min_price,max_price,onsale,stock_quantity,stock_status,rating_count,average_rating,total_sales'
c orders wc_orders 'id,status,currency,type,tax_amount,total_amount,customer_id,billing_email,date_created_gmt,date_updated_gmt,parent_order_id,payment_method,payment_method_title,transaction_id,ip_address,user_agent' &
c oper wc_order_operational_data 'order_id,created_via,date_paid_gmt' &
c items woocommerce_order_items 'order_item_id,order_item_name,order_item_type,order_id' &
c itemmeta woocommerce_order_itemmeta 'order_item_id,meta_key,meta_value' & wait
q "ANALYZE TABLE wp_posts,wp_postmeta,wp_wc_orders,wp_wc_order_operational_data,wp_woocommerce_order_items,wp_woocommerce_order_itemmeta" >/dev/null
q "SELECT (SELECT COUNT(*) FROM wp_posts)+(SELECT COUNT(*) FROM wp_postmeta) productos,(SELECT COUNT(*) FROM wp_wc_orders) pedidos,(SELECT COUNT(*) FROM wp_woocommerce_order_items) lineas,(SELECT COUNT(*) FROM wp_woocommerce_order_itemmeta) detalle"
rm -f "${M:?}"/*.tsv; $L servir "$N" "$P"

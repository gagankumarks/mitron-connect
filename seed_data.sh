#!/bin/bash
# Mitron Connect — Hi.Events complete seed script v2
BASE="http://localhost:8000"
TOKEN="eyJ0eXAiOiJKV1QiLCJhbGciOiJIUzI1NiJ9.eyJpc3MiOiJodHRwOi8vbG9jYWxob3N0OjgwMDAvYXV0aC9sb2dpbiIsImlhdCI6MTc4NDI3NTQ1MywiZXhwIjoxNzg0ODgwMjUzLCJuYmYiOjE3ODQyNzU0NTMsImp0aSI6IkptQXBIbTNnZVVJZVVDT3oiLCJzdWIiOiIzIiwicHJ2IjoiYjViMWFmMWFlZjUxZTIyZTVjYmUzOTRjMzc0NTcyMmFiODBhZDZjYyIsImFjY291bnRfaWQiOjMsInJvbGUiOiJBRE1JTiJ9.Hi3nIXaqWeFoWx46oeS-QzFuo87BYW5mCZ6-Dv8FaWs"
EVENT_ID=2

echo "=== Step 1: Create product category ==="
CAT_RESPONSE=$(curl -s -X POST "$BASE/events/$EVENT_ID/product-categories" \
  -H "Content-Type: application/json" \
  -H "Accept: application/json" \
  -H "Authorization: Bearer $TOKEN" \
  -d '{"name":"General","description":"Standard event tickets","is_hidden":false}')
echo "$CAT_RESPONSE" | python3 -c "import json,sys; d=json.load(sys.stdin); print('Category ID:', d.get('data',{}).get('id','ERROR'), '| Errors:', d.get('errors','none'))"
CAT_ID=$(echo "$CAT_RESPONSE" | python3 -c "import json,sys; d=json.load(sys.stdin); print(d.get('data',{}).get('id',''))")
echo "Using Category ID: $CAT_ID"

echo ""
echo "=== Step 2: Early Bird ticket ==="
curl -s -X POST "$BASE/events/$EVENT_ID/products" \
  -H "Content-Type: application/json" \
  -H "Accept: application/json" \
  -H "Authorization: Bearer $TOKEN" \
  -d "{\"title\":\"Early Bird\",\"description\":\"Limited early access. Save 30%.\",\"type\":\"STANDARD\",\"product_type\":\"TICKET\",\"product_category_id\":$CAT_ID,\"initial_quantity_available\":100,\"max_per_order\":5,\"min_per_order\":1,\"prices\":[{\"price\":1499,\"label\":null}]}" \
  | python3 -c "import json,sys; d=json.load(sys.stdin); print('ID:', d.get('data',{}).get('id','error'), '| Errors:', d.get('errors','OK'))"

echo ""
echo "=== Step 3: General Admission ticket ==="
curl -s -X POST "$BASE/events/$EVENT_ID/products" \
  -H "Content-Type: application/json" \
  -H "Accept: application/json" \
  -H "Authorization: Bearer $TOKEN" \
  -d "{\"title\":\"General Admission\",\"description\":\"Standard 2-day entry to all sessions.\",\"type\":\"STANDARD\",\"product_type\":\"TICKET\",\"product_category_id\":$CAT_ID,\"initial_quantity_available\":500,\"max_per_order\":10,\"min_per_order\":1,\"prices\":[{\"price\":2199,\"label\":null}]}" \
  | python3 -c "import json,sys; d=json.load(sys.stdin); print('ID:', d.get('data',{}).get('id','error'), '| Errors:', d.get('errors','OK'))"

echo ""
echo "=== Step 4: VIP All-Access ticket ==="
curl -s -X POST "$BASE/events/$EVENT_ID/products" \
  -H "Content-Type: application/json" \
  -H "Accept: application/json" \
  -H "Authorization: Bearer $TOKEN" \
  -d "{\"title\":\"VIP All-Access\",\"description\":\"Priority seating, speaker dinner, lounge access.\",\"type\":\"STANDARD\",\"product_type\":\"TICKET\",\"product_category_id\":$CAT_ID,\"initial_quantity_available\":50,\"max_per_order\":2,\"min_per_order\":1,\"prices\":[{\"price\":7999,\"label\":null}]}" \
  | python3 -c "import json,sys; d=json.load(sys.stdin); print('ID:', d.get('data',{}).get('id','error'), '| Errors:', d.get('errors','OK'))"

echo ""
echo "=== Step 5: Verify public products endpoint ==="
curl -s "$BASE/public/events/$EVENT_ID/products" -H "Accept: application/json" \
  | python3 -c "
import json, sys
d = json.load(sys.stdin)
event = d.get('data', {})
print('Event:', event.get('id'), event.get('title'), '| Status:', event.get('status'))
prods = event.get('products', [])
print('Products count:', len(prods))
for p in prods:
    prices = p.get('prices', [])
    price_str = ', '.join([f'INR {pr.get(\"price\",0)/100:.0f}' for pr in prices])
    print(f'  - [{p.get(\"id\")}] {p.get(\"title\")} | {price_str} | qty: {p.get(\"quantity_available\")}')"

echo ""
echo "============================================"
echo "DONE — Backend is ready!"
echo "  Account:     admin@mitron.dev / Password@123"
echo "  Organizer:   Mitron Events (ID: 3)"
echo "  Event ID:    $EVENT_ID"
echo "  API Base:    http://localhost:8000"
echo "  Flutter cmd: flutter run --dart-define=API_BASE_URL=http://10.0.2.2:8000 --dart-define=ORGANIZER_ID=3"
echo "============================================"

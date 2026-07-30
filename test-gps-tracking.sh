#!/bin/bash

# GPS Tracking API Test Script
# Run this script to test all GPS tracking endpoints

BASE_URL="http://localhost:8000/api"
USER_TOKEN=""
MITRA_TOKEN=""
SCHEDULE_ID=""

echo "🧪 GPS Tracking API Test Script"
echo "================================"
echo ""

# Colors for output
GREEN='\033[0;32m'
RED='\033[0;31m'
YELLOW='\033[1;33m'
NC='\033[0m' # No Color

# Test 1: Update User GPS
echo "📍 Test 1: Update User GPS Coordinates"
echo "--------------------------------------"
read -p "Enter User Token: " USER_TOKEN
echo ""

RESPONSE=$(curl -s -X POST "${BASE_URL}/user/update-gps" \
  -H "Authorization: Bearer ${USER_TOKEN}" \
  -H "Content-Type: application/json" \
  -d '{
    "latitude": -6.200000,
    "longitude": 106.816666,
    "accuracy": 10.5,
    "source": "registration"
  }')

echo "Response:"
echo "$RESPONSE" | jq '.'

if echo "$RESPONSE" | jq -e '.success' > /dev/null 2>&1; then
    echo -e "${GREEN}✅ User GPS update successful${NC}"
else
    echo -e "${RED}❌ User GPS update failed${NC}"
fi
echo ""

# Test 2: Get User GPS
echo "📍 Test 2: Get User GPS Coordinates"
echo "------------------------------------"

RESPONSE=$(curl -s -X GET "${BASE_URL}/user/get-gps" \
  -H "Authorization: Bearer ${USER_TOKEN}")

echo "Response:"
echo "$RESPONSE" | jq '.'

if echo "$RESPONSE" | jq -e '.success' > /dev/null 2>&1; then
    echo -e "${GREEN}✅ Get user GPS successful${NC}"
else
    echo -e "${RED}❌ Get user GPS failed${NC}"
fi
echo ""

# Test 3: Mitra Send Location Update
echo "🚗 Test 3: Mitra Send Location Update"
echo "--------------------------------------"
read -p "Enter Mitra Token: " MITRA_TOKEN
read -p "Enter Schedule ID: " SCHEDULE_ID
echo ""

RESPONSE=$(curl -s -X POST "${BASE_URL}/mitra/tracking/update" \
  -H "Authorization: Bearer ${MITRA_TOKEN}" \
  -H "Content-Type: application/json" \
  -d "{
    \"schedule_id\": ${SCHEDULE_ID},
    \"latitude\": -6.195000,
    \"longitude\": 106.820000,
    \"accuracy\": 8.2,
    \"speed\": 5.5,
    \"bearing\": 180.0,
    \"altitude\": 25.0,
    \"status\": \"on_the_way\"
  }")

echo "Response:"
echo "$RESPONSE" | jq '.'

if echo "$RESPONSE" | jq -e '.success' > /dev/null 2>&1; then
    echo -e "${GREEN}✅ Mitra location update successful${NC}"
    DISTANCE=$(echo "$RESPONSE" | jq -r '.data.distance_to_destination')
    echo -e "${YELLOW}📏 Distance to destination: ${DISTANCE}m${NC}"
else
    echo -e "${RED}❌ Mitra location update failed${NC}"
fi
echo ""

# Test 4: Send Multiple Updates (Simulate Movement)
echo "🚗 Test 4: Simulate Mitra Movement (5 updates)"
echo "-----------------------------------------------"

LATITUDES=(-6.195000 -6.196000 -6.197000 -6.198000 -6.199000)
LONGITUDES=(106.820000 106.819000 106.818000 106.817000 106.816666)

for i in {0..4}; do
    echo "Update $((i+1))/5..."
    
    RESPONSE=$(curl -s -X POST "${BASE_URL}/mitra/tracking/update" \
      -H "Authorization: Bearer ${MITRA_TOKEN}" \
      -H "Content-Type: application/json" \
      -d "{
        \"schedule_id\": ${SCHEDULE_ID},
        \"latitude\": ${LATITUDES[$i]},
        \"longitude\": ${LONGITUDES[$i]},
        \"accuracy\": 8.0,
        \"speed\": 5.5,
        \"bearing\": 180.0,
        \"status\": \"on_the_way\"
      }")
    
    DISTANCE=$(echo "$RESPONSE" | jq -r '.data.distance_to_destination')
    STATUS=$(echo "$RESPONSE" | jq -r '.data.status')
    
    echo "  Distance: ${DISTANCE}m | Status: ${STATUS}"
    
    if (( $(echo "$DISTANCE < 100" | bc -l) )); then
        echo -e "  ${YELLOW}⚠️  Approaching destination (< 100m)${NC}"
    fi
    
    if (( $(echo "$DISTANCE < 50" | bc -l) )); then
        echo -e "  ${GREEN}🎯 Arrived at destination!${NC}"
        break
    fi
    
    sleep 2
done
echo ""

# Test 5: User Track Mitra
echo "👤 Test 5: User Track Mitra Real-Time"
echo "--------------------------------------"

RESPONSE=$(curl -s -X GET "${BASE_URL}/user/tracking/${SCHEDULE_ID}" \
  -H "Authorization: Bearer ${USER_TOKEN}")

echo "Response:"
echo "$RESPONSE" | jq '.'

if echo "$RESPONSE" | jq -e '.success' > /dev/null 2>&1; then
    echo -e "${GREEN}✅ User tracking successful${NC}"
    
    # Extract data
    USER_LAT=$(echo "$RESPONSE" | jq -r '.data.user.latitude')
    USER_LNG=$(echo "$RESPONSE" | jq -r '.data.user.longitude')
    MITRA_LAT=$(echo "$RESPONSE" | jq -r '.data.mitra.current_location.latitude')
    MITRA_LNG=$(echo "$RESPONSE" | jq -r '.data.mitra.current_location.longitude')
    DISTANCE=$(echo "$RESPONSE" | jq -r '.data.distance')
    ETA=$(echo "$RESPONSE" | jq -r '.data.estimated_time')
    
    echo ""
    echo "📍 User Location: ($USER_LAT, $USER_LNG)"
    echo "🚗 Mitra Location: ($MITRA_LAT, $MITRA_LNG)"
    echo "📏 Distance: ${DISTANCE}m"
    echo "⏱️  ETA: ${ETA}s"
else
    echo -e "${RED}❌ User tracking failed${NC}"
fi
echo ""

# Test 6: Get Tracking History
echo "📜 Test 6: Get Tracking History"
echo "--------------------------------"

RESPONSE=$(curl -s -X GET "${BASE_URL}/mitra/tracking/history/${SCHEDULE_ID}" \
  -H "Authorization: Bearer ${MITRA_TOKEN}")

echo "Response:"
echo "$RESPONSE" | jq '.'

if echo "$RESPONSE" | jq -e '.success' > /dev/null 2>&1; then
    echo -e "${GREEN}✅ Tracking history retrieved successfully${NC}"
    
    TOTAL_POINTS=$(echo "$RESPONSE" | jq -r '.data.total_points')
    echo -e "${YELLOW}📊 Total tracking points: ${TOTAL_POINTS}${NC}"
    
    # Show first 3 points
    echo ""
    echo "Latest 3 tracking points:"
    echo "$RESPONSE" | jq -r '.data.tracking_logs[0:3] | .[] | "  - \(.timestamp) | Lat: \(.latitude) | Lng: \(.longitude) | Distance: \(.distance_to_destination)m"'
else
    echo -e "${RED}❌ Get tracking history failed${NC}"
fi
echo ""

# Summary
echo "================================"
echo "🎉 Test Suite Completed!"
echo "================================"
echo ""
echo "Results Summary:"
echo "1. Update User GPS: Check output above"
echo "2. Get User GPS: Check output above"
echo "3. Mitra Location Update: Check output above"
echo "4. Mitra Movement Simulation: Check output above"
echo "5. User Track Mitra: Check output above"
echo "6. Tracking History: Check output above"
echo ""
echo "💡 Tips:"
echo "   - Make sure migrations are run: php artisan migrate"
echo "   - User must have GPS coordinates saved before mitra can track"
echo "   - Mitra must be assigned to the schedule"
echo "   - Check Laravel logs if any test fails: tail -f storage/logs/laravel.log"
echo ""

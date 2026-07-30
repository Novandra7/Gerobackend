# GPS Tracking API Documentation# 📍 Dokumentasi API GPS Tracking - Gerobaks



## 📋 Overview## 🎯 Overview



Sistem tracking GPS antara User dan Mitra menggunakan **GPS coordinates dari alamat registrasi User** sebagai titik acuan tetap. Mitra akan dilacak real-time menuju lokasi registrasi user.Sistem GPS Tracking memungkinkan:

- **Mitra** mengirim lokasi real-time mereka saat bekerja

**Implementation Date:** December 18, 2025  - **End User** melacak posisi mitra yang sedang menuju lokasi mereka

**Status:** ✅ COMPLETED- Perhitungan jarak dan estimasi waktu kedatangan (ETA) otomatis



------



## 🗄️ Database Schema## 🔑 Authentication



### 1. Tabel `users` - GPS Fields AddedSemua endpoint memerlukan **Bearer Token** yang didapat dari login.



| Column | Type | Description |```bash

|--------|------|-------------|Authorization: Bearer {your_token_here}

| `latitude` | DECIMAL(10,8) | User's registered address latitude |```

| `longitude` | DECIMAL(11,8) | User's registered address longitude |

| `gps_accuracy` | FLOAT | GPS accuracy in meters |---

| `address_verified` | BOOLEAN | Whether address has been verified with GPS |

| `gps_updated_at` | TIMESTAMP | Last GPS update timestamp |## 📡 API Endpoints



**Index:** `idx_users_gps` on (latitude, longitude)### 1️⃣ Update Lokasi Mitra (Realtime)



### 2. Tabel `tracking_logs` - Real-Time Mitra Tracking**Endpoint:** `POST /api/mitra/update-location`



| Column | Type | Description |**Role:** `mitra` only

|--------|------|-------------|

| `id` | BIGINT UNSIGNED | Primary key |**Deskripsi:** Mitra mengirim lokasi GPS mereka secara berkala (setiap 10-30 detik)

| `schedule_id` | BIGINT UNSIGNED | FK to pickup_schedules |

| `mitra_id` | BIGINT UNSIGNED | FK to users (mitra) |**Request Headers:**

| `user_id` | BIGINT UNSIGNED | FK to users (end user) |```

| `latitude` | DECIMAL(10,8) | Mitra's current latitude |Authorization: Bearer {mitra_token}

| `longitude` | DECIMAL(11,8) | Mitra's current longitude |Content-Type: application/json

| `accuracy` | FLOAT | GPS accuracy in meters |Accept: application/json

| `speed` | FLOAT | Speed in m/s |```

| `bearing` | FLOAT | Direction in degrees (0-360) |

| `altitude` | FLOAT | Altitude in meters |**Request Body:**

| `status` | ENUM | on_the_way, arrived, completed |```json

| `distance_to_destination` | FLOAT | Distance to user in meters |{

| `created_at` | TIMESTAMP | Tracking point timestamp |  "latitude": -6.2088,

| `updated_at` | TIMESTAMP | Last update |  "longitude": 106.8456

}

**Indexes:**```

- `idx_schedule_tracking` on (schedule_id, created_at)

- `idx_mitra_tracking` on (mitra_id, created_at)**Validasi:**

- `idx_user_tracking` on (user_id, created_at)- `latitude`: required, numeric, antara -90 hingga 90

- `idx_gps_location` on (latitude, longitude)- `longitude`: required, numeric, antara -180 hingga 180



---**Response Success (200):**

```json

## 📡 API Endpoints{

  "success": true,

### 1. Update User GPS Coordinates  "message": "Location updated successfully",

  "data": {

Digunakan saat registrasi atau update profil user untuk menyimpan koordinat GPS alamat.    "mitra_id": 7,

    "current_location": {

**Endpoint:** `POST /api/user/update-gps`      "latitude": -6.2514,

      "longitude": 106.7765,

**Headers:**      "last_update": "2025-12-03 02:01:28"

```    }

Authorization: Bearer {token}  }

Content-Type: application/json}

``````



**Request Body:****Response Error (422):**

```json```json

{{

  "latitude": -6.200000,  "success": false,

  "longitude": 106.816666,  "message": "Validation error",

  "accuracy": 10.5,  "errors": {

  "source": "registration"    "latitude": ["The latitude field must be between -90 and 90."],

}    "longitude": ["The longitude field must be between -180 and 180."]

```  }

}

**Response Success (200):**```

```json

{**Response Error (403):**

  "success": true,```json

  "message": "GPS coordinates updated successfully",{

  "data": {  "success": false,

    "user_id": 123,  "message": "You are not authorized as mitra"

    "latitude": -6.2,}

    "longitude": 106.816666,```

    "accuracy": 10.5,

    "address": "Jl. Sudirman No. 123, Jakarta",**Contoh Flutter/Dart:**

    "address_verified": true,```dart

    "gps_updated_at": "2025-12-18T10:30:00Z"import 'package:geolocator/geolocator.dart';

  }import 'package:http/http.dart' as http;

}import 'dart:convert';

```

Future<void> updateMitraLocation(Position position, String token) async {

**Validation Rules:**  final url = Uri.parse('http://your-api.com/api/mitra/update-location');

- `latitude`: required, numeric, between -90 and 90  

- `longitude`: required, numeric, between -180 and 180  final response = await http.post(

- `accuracy`: optional, numeric, min 0    url,

- `source`: optional, in (registration, profile_update, manual)    headers: {

      'Authorization': 'Bearer $token',

---      'Content-Type': 'application/json',

      'Accept': 'application/json',

### 2. Get User GPS Coordinates    },

    body: jsonEncode({

Mendapatkan GPS coordinates user yang tersimpan (untuk referensi tracking).      'latitude': position.latitude,

      'longitude': position.longitude,

**Endpoint:** `GET /api/user/get-gps`    }),

  );

**Headers:**

```  if (response.statusCode == 200) {

Authorization: Bearer {token}    final data = jsonDecode(response.body);

```    print('Location updated: ${data['message']}');

  } else {

**Response Success (200):**    print('Error: ${response.body}');

```json  }

{}

  "success": true,

  "data": {// Panggil fungsi ini setiap 15 detik

    "user_id": 123,Timer.periodic(Duration(seconds: 15), (timer) async {

    "latitude": -6.2,  Position position = await Geolocator.getCurrentPosition();

    "longitude": 106.816666,  await updateMitraLocation(position, mitraToken);

    "accuracy": 10.5,});

    "address": "Jl. Sudirman No. 123, Jakarta",```

    "address_verified": true,

    "gps_updated_at": "2025-12-18T10:30:00Z"---

  }

}### 2️⃣ Lihat Lokasi Mitra Sendiri

```

**Endpoint:** `GET /api/mitra/my-location`

**Response Error (404):**

```json**Role:** `mitra` only

{

  "success": false,**Deskripsi:** Mitra dapat melihat lokasi GPS mereka yang tersimpan

  "message": "GPS coordinates not available. Please update your address."

}**Request Headers:**

``````

Authorization: Bearer {mitra_token}

---Accept: application/json

```

### 3. Mitra Send Location Update

**Response Success (200):**

Mitra mengirim posisi GPS real-time saat perjalanan menuju user.```json

{

**Endpoint:** `POST /api/mitra/tracking/update`  "success": true,

  "data": {

**Headers:**    "mitra_id": 7,

```    "name": "Siti Nurhaliza",

Authorization: Bearer {mitra_token}    "current_location": {

Content-Type: application/json      "latitude": -6.2514,

```      "longitude": 106.7765,

      "last_update": "2025-12-03 02:01:28"

**Request Body:**    },

```json    "is_location_active": true

{  }

  "schedule_id": 456,}

  "latitude": -6.195000,```

  "longitude": 106.820000,

  "accuracy": 8.2,**Keterangan:**

  "speed": 5.5,- `is_location_active`: `true` jika lokasi di-update dalam 5 menit terakhir

  "bearing": 180.0,

  "altitude": 25.0,**Contoh Flutter/Dart:**

  "status": "on_the_way"```dart

}Future<Map<String, dynamic>> getMyLocation(String token) async {

```  final url = Uri.parse('http://your-api.com/api/mitra/my-location');

  

**Response Success (200):**  final response = await http.get(

```json    url,

{    headers: {

  "success": true,      'Authorization': 'Bearer $token',

  "message": "Location updated successfully",      'Accept': 'application/json',

  "data": {    },

    "tracking_id": 789,  );

    "schedule_id": 456,

    "mitra_id": 10,  if (response.statusCode == 200) {

    "user_id": 123,    return jsonDecode(response.body)['data'];

    "latitude": -6.195,  } else {

    "longitude": 106.82,    throw Exception('Failed to load location');

    "distance_to_destination": 550.5,  }

    "estimated_time": 120,}

    "status": "on_the_way",```

    "updated_at": "2025-12-18T10:35:00Z"

  }---

}

```### 3️⃣ Tracking Lokasi Mitra (Untuk End User)



**Features:****Endpoint:** `GET /api/user/tracking/{schedule_id}`

- Automatically calculates distance to destination using Haversine formula

- Auto-updates schedule status to "arrived" if distance <= 50 meters**Role:** `end_user` only

- Calculates ETA based on current speed

- Logs all tracking points in `tracking_logs` table**Deskripsi:** End user melacak posisi mitra yang sedang menuju lokasi mereka



**Validation Rules:****Request Headers:**

- `schedule_id`: required, exists in pickup_schedules```

- `latitude`: required, numeric, between -90 and 90Authorization: Bearer {user_token}

- `longitude`: required, numeric, between -180 and 180Accept: application/json

- `accuracy`: optional, numeric, min 0```

- `speed`: optional, numeric, min 0

- `bearing`: optional, numeric, between 0 and 360**Response Success (200):**

- `altitude`: optional, numeric```json

- `status`: optional, in (on_the_way, arrived, completed){

  "success": true,

---  "data": {

    "schedule_id": 137,

### 4. User Get Mitra Real-Time Location    "status": "on_the_way",

    "scheduled_date": "2025-12-03",

User mengambil posisi terakhir mitra untuk tracking real-time di map.    "scheduled_time": "07:00:00",

    "user_location": {

**Endpoint:** `GET /api/user/tracking/{schedule_id}`      "latitude": -6.2568,

      "longitude": 106.7813,

**Headers:**      "address": "Jl. Senopati No. 183, Jakarta Selatan, DKI Jakarta"

```    },

Authorization: Bearer {user_token}    "mitra_location": {

```      "latitude": -6.1711,

      "longitude": 106.7693,

**Response Success (200):**      "last_update": "2025-12-03 02:10:28",

```json      "is_active": true

{    },

  "success": true,    "mitra": {

  "data": {      "id": 5,

    "schedule_id": 456,      "name": "Ahmad Kurniawan",

    "user": {      "phone": "081345678901",

      "id": 123,      "vehicle_plate": "B 1234 ABC",

      "name": "John Doe",      "photo": "https://example.com/photos/mitra.jpg"

      "address": "Jl. Sudirman No. 123, Jakarta",    },

      "latitude": -6.2,    "distance_km": 9.62,

      "longitude": 106.816666    "estimated_arrival_minutes": 19

    },  }

    "mitra": {}

      "id": 10,```

      "name": "Mitra Ahmad",

      "phone": "081234567890",**Response - Mitra Belum Ada GPS:**

      "current_location": {```json

        "latitude": -6.195,{

        "longitude": 106.82,  "success": true,

        "accuracy": 8.2,  "data": {

        "speed": 5.5,    "schedule_id": 137,

        "bearing": 180,    "status": "accepted",

        "updated_at": "2025-12-18T10:35:00Z"    "user_location": {

      }      "latitude": -6.2568,

    },      "longitude": 106.7813,

    "distance": 550.5,      "address": "Jl. Senopati No. 183"

    "estimated_time": 120,    },

    "status": "on_the_way",    "mitra_location": null,

    "route_polyline": "[{\"lat\":-6.195,\"lng\":106.82}]"    "mitra": {

  }      "id": 5,

}      "name": "Ahmad Kurniawan"

```    },

    "message": "Mitra GPS location not available yet"

**Response Error (404):**  }

```json}

{```

  "success": false,

  "message": "No tracking data available yet"**Response Error (404):**

}```json

```{

  "success": false,

**Response Error (403):**  "message": "Pickup schedule not found or you do not have permission to view it"

```json}

{```

  "success": false,

  "message": "Unauthorized access"**Response Error (404):**

}```json

```{

  "success": false,

---  "message": "No mitra assigned to this pickup schedule yet"

}

### 5. Get Tracking History```



Mendapatkan history tracking points untuk sebuah schedule.**Contoh Flutter/Dart:**

```dart

**Endpoint:** `GET /api/mitra/tracking/history/{schedule_id}`import 'package:flutter/material.dart';

import 'package:google_maps_flutter/google_maps_flutter.dart';

**Headers:**import 'package:http/http.dart' as http;

```import 'dart:convert';

Authorization: Bearer {token}import 'dart:async';

```

class TrackingScreen extends StatefulWidget {

**Response Success (200):**  final int scheduleId;

```json  final String userToken;

{

  "success": true,  TrackingScreen({required this.scheduleId, required this.userToken});

  "data": {

    "schedule_id": 456,  @override

    "total_points": 42,  _TrackingScreenState createState() => _TrackingScreenState();

    "tracking_logs": [}

      {

        "id": 789,class _TrackingScreenState extends State<TrackingScreen> {

        "latitude": -6.195,  GoogleMapController? mapController;

        "longitude": 106.82,  Map<String, dynamic>? trackingData;

        "accuracy": 8.2,  Timer? trackingTimer;

        "speed": 5.5,  Set<Marker> markers = {};

        "bearing": 180,  List<LatLng> polylineCoordinates = [];

        "distance_to_destination": 550.5,

        "status": "on_the_way",  @override

        "timestamp": "2025-12-18T10:35:00Z"  void initState() {

      }    super.initState();

    ]    fetchTrackingData();

  }    

}    // Polling setiap 10 detik

```    trackingTimer = Timer.periodic(Duration(seconds: 10), (timer) {

      fetchTrackingData();

**Access Control:**    });

- Accessible by schedule owner (user) or assigned mitra  }

- Returns last 100 tracking points ordered by timestamp DESC

  @override

---  void dispose() {

    trackingTimer?.cancel();

## 🔧 Distance Calculation    super.dispose();

  }

System menggunakan **Haversine Formula** untuk menghitung jarak antara dua koordinat GPS:

  Future<void> fetchTrackingData() async {

```php    final url = Uri.parse(

private function calculateDistance($lat1, $lon1, $lat2, $lon2)      'http://your-api.com/api/user/tracking/${widget.scheduleId}'

{    );

    $earthRadius = 6371000; // Earth radius in meters    

    final response = await http.get(

    $latFrom = deg2rad($lat1);      url,

    $lonFrom = deg2rad($lon1);      headers: {

    $latTo = deg2rad($lat2);        'Authorization': 'Bearer ${widget.userToken}',

    $lonTo = deg2rad($lon2);        'Accept': 'application/json',

      },

    $latDelta = $latTo - $latFrom;    );

    $lonDelta = $lonTo - $lonFrom;

    if (response.statusCode == 200) {

    $a = sin($latDelta / 2) * sin($latDelta / 2) +      final data = jsonDecode(response.body)['data'];

         cos($latFrom) * cos($latTo) *      setState(() {

         sin($lonDelta / 2) * sin($lonDelta / 2);        trackingData = data;

            updateMarkers();

    $c = 2 * atan2(sqrt($a), sqrt(1 - $a));      });

    }

    return $earthRadius * $c; // Returns distance in meters  }

}

```  void updateMarkers() {

    if (trackingData == null) return;

---

    markers.clear();

## 🎯 Usage Flow

    // Marker lokasi user

### User Side Flow:    final userLat = trackingData!['user_location']['latitude'];

    final userLng = trackingData!['user_location']['longitude'];

1. **Registration:**    markers.add(Marker(

   ```dart      markerId: MarkerId('user'),

   POST /api/user/update-gps      position: LatLng(userLat, userLng),

   {      infoWindow: InfoWindow(title: 'Lokasi Anda'),

     "latitude": -6.200000,      icon: BitmapDescriptor.defaultMarkerWithHue(BitmapDescriptor.hueBlue),

     "longitude": 106.816666,    ));

     "accuracy": 10.5,

     "source": "registration"    // Marker lokasi mitra (jika ada)

   }    if (trackingData!['mitra_location'] != null) {

   ```      final mitraLat = trackingData!['mitra_location']['latitude'];

      final mitraLng = trackingData!['mitra_location']['longitude'];

2. **Track Mitra (Polling every 5 seconds):**      markers.add(Marker(

   ```dart        markerId: MarkerId('mitra'),

   while (tracking) {        position: LatLng(mitraLat, mitraLng),

     GET /api/user/tracking/{schedule_id}        infoWindow: InfoWindow(

     // Display mitra position on map          title: trackingData!['mitra']['name'],

     await Future.delayed(Duration(seconds: 5));          snippet: 'ETA: ${trackingData!['estimated_arrival_minutes']} menit',

   }        ),

   ```        icon: BitmapDescriptor.defaultMarkerWithHue(BitmapDescriptor.hueGreen),

      ));

### Mitra Side Flow:

      // Update camera untuk melihat kedua marker

1. **Start Journey:**      if (mapController != null) {

   - Mitra accepts schedule        mapController!.animateCamera(

   - Start GPS location service          CameraUpdate.newLatLngBounds(

            LatLngBounds(

2. **Send Location Updates (Every 5 seconds):**              southwest: LatLng(

   ```dart                userLat < mitraLat ? userLat : mitraLat,

   while (onTheWay) {                userLng < mitraLng ? userLng : mitraLng,

     Position position = await Geolocator.getCurrentPosition();              ),

                   northeast: LatLng(

     POST /api/mitra/tracking/update                userLat > mitraLat ? userLat : mitraLat,

     {                userLng > mitraLng ? userLng : mitraLng,

       "schedule_id": 456,              ),

       "latitude": position.latitude,            ),

       "longitude": position.longitude,            100.0, // padding

       "accuracy": position.accuracy,          ),

       "speed": position.speed,        );

       "bearing": position.heading,      }

       "status": "on_the_way"    }

     }  }

     

     await Future.delayed(Duration(seconds: 5));  @override

   }  Widget build(BuildContext context) {

   ```    return Scaffold(

      appBar: AppBar(

3. **Auto Arrival Detection:**        title: Text('Tracking Mitra'),

   - Backend automatically updates status to "arrived" when distance <= 50m      ),

   - Mitra app receives status update      body: Column(

        children: [

---          // Info card

          if (trackingData != null)

## 🧪 Testing            Card(

              margin: EdgeInsets.all(16),

### Test User GPS Update:              child: Padding(

```bash                padding: EdgeInsets.all(16),

curl -X POST http://localhost:8000/api/user/update-gps \                child: Column(

  -H "Authorization: Bearer YOUR_TOKEN" \                  crossAxisAlignment: CrossAxisAlignment.start,

  -H "Content-Type: application/json" \                  children: [

  -d '{                    Text(

    "latitude": -6.200000,                      trackingData!['mitra']['name'],

    "longitude": 106.816666,                      style: TextStyle(

    "accuracy": 10.5,                        fontSize: 18,

    "source": "registration"                        fontWeight: FontWeight.bold,

  }'                      ),

```                    ),

                    SizedBox(height: 8),

### Test Mitra Location Update:                    Text('Plat: ${trackingData!['mitra']['vehicle_plate']}'),

```bash                    Text('Telepon: ${trackingData!['mitra']['phone']}'),

curl -X POST http://localhost:8000/api/mitra/tracking/update \                    SizedBox(height: 8),

  -H "Authorization: Bearer MITRA_TOKEN" \                    if (trackingData!['mitra_location'] != null) ...[

  -H "Content-Type: application/json" \                      Row(

  -d '{                        mainAxisAlignment: MainAxisAlignment.spaceBetween,

    "schedule_id": 1,                        children: [

    "latitude": -6.195000,                          Text(

    "longitude": 106.820000,                            '📍 Jarak: ${trackingData!['distance_km']} km',

    "speed": 5.5,                            style: TextStyle(fontWeight: FontWeight.bold),

    "bearing": 180,                          ),

    "status": "on_the_way"                          Text(

  }'                            '⏱️ ETA: ${trackingData!['estimated_arrival_minutes']} menit',

```                            style: TextStyle(fontWeight: FontWeight.bold),

                          ),

### Test User Tracking:                        ],

```bash                      ),

curl -X GET http://localhost:8000/api/user/tracking/1 \                      SizedBox(height: 4),

  -H "Authorization: Bearer USER_TOKEN"                      Text(

```                        'Update: ${trackingData!['mitra_location']['last_update']}',

                        style: TextStyle(fontSize: 12, color: Colors.grey),

---                      ),

                      if (trackingData!['mitra_location']['is_active'])

## 📊 Implementation Summary                        Chip(

                          label: Text('🟢 Aktif'),

### ✅ Completed Components:                          backgroundColor: Colors.green[100],

                        )

1. **Database:**                      else

   - ✅ Added GPS fields to users table (migration)                        Chip(

   - ✅ Created tracking_logs table (migration)                          label: Text('🔴 Tidak Aktif'),

   - ✅ Added proper indexes for performance                          backgroundColor: Colors.red[100],

                        ),

2. **Models:**                    ] else

   - ✅ Updated User model with GPS fields                      Text(

   - ✅ Created TrackingLog model with relationships                        'Menunggu lokasi GPS mitra...',

                        style: TextStyle(color: Colors.orange),

3. **Controllers:**                      ),

   - ✅ UserGPSController (updateGPS, getGPS)                  ],

   - ✅ MitraTrackingController (updateLocationNew, getUserTracking, getTrackingHistory)                ),

   - ✅ Haversine distance calculation              ),

   - ✅ Auto-arrival detection (distance <= 50m)            ),

          

4. **Routes:**          // Map

   - ✅ POST /api/user/update-gps          Expanded(

   - ✅ GET /api/user/get-gps            child: GoogleMap(

   - ✅ GET /api/user/tracking/{schedule_id}              onMapCreated: (controller) {

   - ✅ POST /api/mitra/tracking/update                mapController = controller;

   - ✅ GET /api/mitra/tracking/history/{schedule_id}              },

              initialCameraPosition: CameraPosition(

### 🎯 Key Features:                target: trackingData != null

                    ? LatLng(

- ✅ User GPS stored from registration (fixed destination)                        trackingData!['user_location']['latitude'],

- ✅ Mitra real-time location tracking                        trackingData!['user_location']['longitude'],

- ✅ Distance calculation using Haversine formula                      )

- ✅ Automatic arrival detection (50m threshold)                    : LatLng(-6.2088, 106.8456), // Default Jakarta

- ✅ ETA calculation based on speed                zoom: 14,

- ✅ Route polyline generation              ),

- ✅ Tracking history (last 100 points)              markers: markers,

- ✅ Access control (mitra/user authorization)              myLocationEnabled: true,

              myLocationButtonEnabled: true,

---            ),

          ),

## 🚀 Next Steps for Flutter Integration:        ],

      ),

1. **User Registration:**    );

   - Add GPS permission request  }

   - Geocode address to get lat/lng}

   - Call POST /api/user/update-gps```



2. **User Tracking Map:**---

   - Implement polling (5 second interval)

   - Display Google Maps with:### 4️⃣ Riwayat Tracking (Placeholder)

     - Red marker: User location (FIXED)

     - Blue marker: Mitra location (MOVING)**Endpoint:** `GET /api/user/tracking/{schedule_id}/history`

     - Polyline: Route traveled

**Status:** Coming soon (belum diimplementasikan)

3. **Mitra App:**

   - Start location service when journey begins---

   - Send updates every 5 seconds

   - Show distance/ETA to destination## 🗺️ Data GPS yang Sudah Tersedia



4. **Notifications:**Database sudah di-populate dengan data Jakarta:

   - Alert user when mitra is close (< 100m)

   - Alert mitra when arrived (< 50m)### Wilayah Jakarta:

1. **Jakarta Pusat** (-6.2088, 106.8456)

---   - Jl. Sudirman, Jl. Thamrin, Jl. MH Thamrin, Jl. Kebon Sirih, Jl. Cikini



**📅 Created:** December 18, 2025  2. **Jakarta Selatan** (-6.2608, 106.7834)

**👨‍💻 Status:** Production Ready     - Jl. Kemang Raya, Jl. Fatmawati, Jl. Senopati, Jl. Prapanca, Jl. Blok M

**🔖 Version:** 1.0.0

3. **Jakarta Utara** (-6.1385, 106.8631)
   - Jl. Pluit, Jl. Kelapa Gading, Jl. Ancol, Jl. Sunter, Jl. Yos Sudarso

4. **Jakarta Timur** (-6.2250, 106.9004)
   - Jl. Cakung, Jl. Cipinang, Jl. Pulo Gadung, Jl. Jatinegara, Jl. Rawamangun

5. **Jakarta Barat** (-6.1675, 106.7593)
   - Jl. Panjang, Jl. Meruya, Jl. Daan Mogot, Jl. Kembangan, Jl. Cengkareng

### Data yang Sudah Tersedia:
- ✅ 13 end users dengan alamat dan GPS coordinates
- ✅ 4 mitra dengan lokasi real-time
- ✅ 23 pickup schedules dengan lokasi pickup

---

## 📊 Perhitungan Jarak & ETA

### Formula Haversine
Backend menggunakan formula Haversine untuk menghitung jarak akurat antara 2 koordinat GPS:

```
a = sin²(Δφ/2) + cos φ1 ⋅ cos φ2 ⋅ sin²(Δλ/2)
c = 2 ⋅ atan2(√a, √(1−a))
d = R ⋅ c
```

Dimana:
- φ = latitude (dalam radian)
- λ = longitude (dalam radian)
- R = radius bumi (6371 km)

### Estimasi Waktu Kedatangan (ETA)
```
ETA (menit) = (jarak_km / 30 km/jam) × 60
```

Asumsi kecepatan rata-rata: **30 km/jam** (kecepatan kendaraan di Jakarta)

---

## 🔄 Flow Implementasi

### Untuk Mitra App:

```mermaid
graph TD
    A[Mitra Login] --> B[Terima Pickup Schedule]
    B --> C[Tekan 'On The Way']
    C --> D[Start GPS Tracking]
    D --> E[Kirim Lokasi setiap 15 detik]
    E --> F{Sudah Sampai?}
    F -->|Belum| E
    F -->|Ya| G[Stop GPS Tracking]
```

**Implementasi:**
1. Request permission GPS dari user
2. Saat status berubah ke "on_the_way", mulai tracking
3. Background service kirim lokasi ke API setiap 15 detik
4. Saat status berubah ke "arrived" atau "completed", stop tracking

### Untuk End User App:

```mermaid
graph TD
    A[User Lihat Schedule] --> B{Ada Mitra?}
    B -->|Tidak| C[Tampilkan 'Menunggu Mitra']
    B -->|Ya| D[Tekan 'Track Mitra']
    D --> E[Polling API setiap 10 detik]
    E --> F[Update Map & ETA]
    F --> G{Mitra Arrived?}
    G -->|Belum| E
    G -->|Ya| H[Notifikasi 'Mitra Telah Tiba']
```

**Implementasi:**
1. Tampilkan tombol "Track Mitra" jika status "on_the_way"
2. Buka screen tracking dengan Google Maps
3. Polling endpoint tracking setiap 10 detik
4. Update marker mitra di map
5. Tampilkan jarak dan ETA secara real-time

---

## 📱 Dependencies Flutter

Tambahkan di `pubspec.yaml`:

```yaml
dependencies:
  flutter:
    sdk: flutter
  
  # GPS & Location
  geolocator: ^11.0.0
  permission_handler: ^11.3.0
  
  # Maps
  google_maps_flutter: ^2.6.0
  
  # HTTP & State Management
  http: ^1.2.0
  provider: ^6.1.0
  
  # Background Service
  flutter_background_service: ^5.0.0
```

---

## 🔐 Permission Requirements

### Android (`android/app/src/main/AndroidManifest.xml`):

```xml
<manifest>
    <uses-permission android:name="android.permission.INTERNET" />
    <uses-permission android:name="android.permission.ACCESS_FINE_LOCATION" />
    <uses-permission android:name="android.permission.ACCESS_COARSE_LOCATION" />
    <uses-permission android:name="android.permission.ACCESS_BACKGROUND_LOCATION" />
    <uses-permission android:name="android.permission.FOREGROUND_SERVICE" />
</manifest>
```

### iOS (`ios/Runner/Info.plist`):

```xml
<key>NSLocationWhenInUseUsageDescription</key>
<string>Kami memerlukan lokasi Anda untuk tracking pengambilan sampah</string>
<key>NSLocationAlwaysAndWhenInUseUsageDescription</key>
<string>Kami memerlukan lokasi Anda untuk tracking real-time</string>
<key>UIBackgroundModes</key>
<array>
    <string>location</string>
</array>
```

---

## 🐛 Error Handling

### Common Errors:

**1. GPS Permission Denied**
```dart
if (await Permission.location.isDenied) {
  // Show dialog asking user to enable permission
  showDialog(...);
}
```

**2. GPS Not Available**
```dart
bool serviceEnabled = await Geolocator.isLocationServiceEnabled();
if (!serviceEnabled) {
  // Show dialog asking user to enable GPS
}
```

**3. Network Error**
```dart
try {
  await updateLocation();
} catch (e) {
  // Queue the update for retry
  print('Network error: $e');
}
```

**4. Token Expired (401)**
```dart
if (response.statusCode == 401) {
  // Redirect to login
  Navigator.pushReplacementNamed(context, '/login');
}
```

---

## ⚡ Performance Tips

### Untuk Mitra App:
- ✅ Update setiap **15 detik** (jangan terlalu sering)
- ✅ Gunakan `accuracy: LocationAccuracy.high` hanya saat on_the_way
- ✅ Stop tracking saat status bukan "on_the_way"
- ✅ Queue updates jika offline, kirim saat online lagi

### Untuk User App:
- ✅ Polling setiap **10 detik** (bukan 1 detik)
- ✅ Stop polling jika app di-minimize
- ✅ Cache last known location untuk ditampilkan instant
- ✅ Show loading indicator saat fetch data

---

## 🧪 Testing

### Test Data:
```
Mitra Token: 171|vjHVLfdGeNb22dKYR5DeoqtjZXVQp6Tm9m2DCssD19889e40
User Token: 173|zF8MyQ1YX7m1PHFNWq2BUkuA17HDqw1wK4IgpBFgfaf792e5
Schedule ID: 137
```

### Test Coordinates (Jakarta):
```dart
// Jakarta Pusat
LatLng jakartaPusat = LatLng(-6.2088, 106.8456);

// Jakarta Selatan
LatLng jakartaSelatan = LatLng(-6.2608, 106.7834);

// Jakarta Utara
LatLng jakartaUtara = LatLng(-6.1385, 106.8631);
```

---

## 📞 Support

Jika ada pertanyaan atau bug, hubungi backend team:
- **API Base URL:** `http://your-domain.com/api`
- **Documentation:** `/api/documentation`

---

## 🎉 Selesai!

GPS Tracking system sudah **production ready**! 

**Happy Coding! 🚀**

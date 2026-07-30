# GPS Tracking - Quick Reference for Flutter

## 🎯 Quick API Reference

### Base URL
```dart
static const String baseUrl = 'https://gerobaks.dumeg.com';
// OR for local testing:
// static const String baseUrl = 'http://localhost:8000';
```

---

## 📍 User GPS Update (Saat Registrasi)

```dart
Future<void> updateUserGPS(double lat, double lng) async {
  final token = await _getToken();
  
  final response = await http.post(
    Uri.parse('$baseUrl/api/user/update-gps'),
    headers: {
      'Authorization': 'Bearer $token',
      'Content-Type': 'application/json',
    },
    body: json.encode({
      'latitude': lat,
      'longitude': lng,
      'accuracy': 10.0,
      'source': 'registration',
    }),
  );

  if (response.statusCode == 200) {
    final data = json.decode(response.body);
    print('✅ GPS saved: ${data['data']}');
  } else {
    print('❌ Error: ${response.body}');
  }
}
```

**When to call:**
- After user inputs address during registration
- After geocoding address to get coordinates
- When user updates profile address

---

## 🚗 Mitra Send Location Update

```dart
import 'package:geolocator/geolocator.dart';

// Start tracking when mitra begins journey
void startLocationTracking(int scheduleId) {
  _locationTimer = Timer.periodic(Duration(seconds: 5), (timer) async {
    try {
      Position position = await Geolocator.getCurrentPosition(
        desiredAccuracy: LocationAccuracy.high,
      );
      
      await _sendLocationUpdate(scheduleId, position);
    } catch (e) {
      print('❌ Location error: $e');
    }
  });
}

Future<void> _sendLocationUpdate(int scheduleId, Position position) async {
  final token = await _getToken();
  
  final response = await http.post(
    Uri.parse('$baseUrl/api/mitra/tracking/update'),
    headers: {
      'Authorization': 'Bearer $token',
      'Content-Type': 'application/json',
    },
    body: json.encode({
      'schedule_id': scheduleId,
      'latitude': position.latitude,
      'longitude': position.longitude,
      'accuracy': position.accuracy,
      'speed': position.speed,
      'bearing': position.heading,
      'altitude': position.altitude,
      'status': 'on_the_way',
    }),
  );

  if (response.statusCode == 200) {
    final data = json.decode(response.body);
    print('✅ Location sent: ${data['data']['distance_to_destination']}m remaining');
    
    // Check if arrived
    if (data['data']['distance_to_destination'] < 50) {
      print('🎯 Arrived at destination!');
      stopLocationTracking();
    }
  }
}

void stopLocationTracking() {
  _locationTimer?.cancel();
  print('⏹️ Location tracking stopped');
}
```

**When to call:**
- Start: When mitra clicks "Start Journey"
- Stop: When pickup completed or cancelled

---

## 👤 User Track Mitra Real-Time

```dart
import 'dart:async';

Stream<TrackingData> trackMitraLocation(int scheduleId) async* {
  while (true) {
    try {
      final token = await _getToken();
      
      final response = await http.get(
        Uri.parse('$baseUrl/api/user/tracking/$scheduleId'),
        headers: {
          'Authorization': 'Bearer $token',
        },
      );

      if (response.statusCode == 200) {
        final data = json.decode(response.body);
        yield TrackingData.fromJson(data['data']);
      } else if (response.statusCode == 404) {
        print('⏳ Waiting for mitra to start journey...');
      }
    } catch (e) {
      print('❌ Tracking error: $e');
    }

    // Poll every 5 seconds
    await Future.delayed(Duration(seconds: 5));
  }
}

// Usage in widget:
StreamBuilder<TrackingData>(
  stream: trackMitraLocation(widget.scheduleId),
  builder: (context, snapshot) {
    if (!snapshot.hasData) {
      return CircularProgressIndicator();
    }
    
    final tracking = snapshot.data!;
    return GoogleMap(
      markers: {
        // User location (RED - FIXED)
        Marker(
          markerId: MarkerId('user'),
          position: LatLng(
            tracking.user.latitude,
            tracking.user.longitude,
          ),
          icon: BitmapDescriptor.defaultMarkerWithHue(
            BitmapDescriptor.hueRed,
          ),
        ),
        // Mitra location (BLUE - MOVING)
        Marker(
          markerId: MarkerId('mitra'),
          position: LatLng(
            tracking.mitra.currentLocation.latitude,
            tracking.mitra.currentLocation.longitude,
          ),
          icon: BitmapDescriptor.defaultMarkerWithHue(
            BitmapDescriptor.hueBlue,
          ),
        ),
      },
    );
  },
)
```

---

## 📦 Model Classes

```dart
class TrackingData {
  final int scheduleId;
  final UserLocation user;
  final MitraLocation mitra;
  final double distance;
  final int? estimatedTime;
  final String status;

  TrackingData({
    required this.scheduleId,
    required this.user,
    required this.mitra,
    required this.distance,
    this.estimatedTime,
    required this.status,
  });

  factory TrackingData.fromJson(Map<String, dynamic> json) {
    return TrackingData(
      scheduleId: json['schedule_id'],
      user: UserLocation.fromJson(json['user']),
      mitra: MitraLocation.fromJson(json['mitra']),
      distance: json['distance'].toDouble(),
      estimatedTime: json['estimated_time'],
      status: json['status'],
    );
  }
}

class UserLocation {
  final int id;
  final String name;
  final String address;
  final double latitude;
  final double longitude;

  UserLocation({
    required this.id,
    required this.name,
    required this.address,
    required this.latitude,
    required this.longitude,
  });

  factory UserLocation.fromJson(Map<String, dynamic> json) {
    return UserLocation(
      id: json['id'],
      name: json['name'],
      address: json['address'],
      latitude: json['latitude'].toDouble(),
      longitude: json['longitude'].toDouble(),
    );
  }
}

class MitraLocation {
  final int id;
  final String name;
  final String phone;
  final CurrentLocation currentLocation;

  MitraLocation({
    required this.id,
    required this.name,
    required this.phone,
    required this.currentLocation,
  });

  factory MitraLocation.fromJson(Map<String, dynamic> json) {
    return MitraLocation(
      id: json['id'],
      name: json['name'],
      phone: json['phone'],
      currentLocation: CurrentLocation.fromJson(json['current_location']),
    );
  }
}

class CurrentLocation {
  final double latitude;
  final double longitude;
  final double accuracy;
  final double speed;
  final double bearing;
  final DateTime updatedAt;

  CurrentLocation({
    required this.latitude,
    required this.longitude,
    required this.accuracy,
    required this.speed,
    required this.bearing,
    required this.updatedAt,
  });

  factory CurrentLocation.fromJson(Map<String, dynamic> json) {
    return CurrentLocation(
      latitude: json['latitude'].toDouble(),
      longitude: json['longitude'].toDouble(),
      accuracy: json['accuracy'].toDouble(),
      speed: json['speed'].toDouble(),
      bearing: json['bearing'].toDouble(),
      updatedAt: DateTime.parse(json['updated_at']),
    );
  }
}
```

---

## 🔐 Permissions Required

### Android (`android/app/src/main/AndroidManifest.xml`):
```xml
<uses-permission android:name="android.permission.ACCESS_FINE_LOCATION" />
<uses-permission android:name="android.permission.ACCESS_COARSE_LOCATION" />
<uses-permission android:name="android.permission.ACCESS_BACKGROUND_LOCATION" />
```

### iOS (`ios/Runner/Info.plist`):
```xml
<key>NSLocationWhenInUseUsageDescription</key>
<string>We need your location to track pickup progress</string>
<key>NSLocationAlwaysUsageDescription</key>
<string>We need your location to track mitra in background</string>
```

---

## 📦 Dependencies

Add to `pubspec.yaml`:
```yaml
dependencies:
  geolocator: ^10.1.0
  google_maps_flutter: ^2.5.0
  permission_handler: ^11.0.1
  http: ^1.1.0
```

---

## 🎨 UI Example: Tracking Screen

```dart
class TrackingScreen extends StatefulWidget {
  final int scheduleId;

  const TrackingScreen({required this.scheduleId});

  @override
  _TrackingScreenState createState() => _TrackingScreenState();
}

class _TrackingScreenState extends State<TrackingScreen> {
  late Stream<TrackingData> _trackingStream;

  @override
  void initState() {
    super.initState();
    _trackingStream = trackMitraLocation(widget.scheduleId);
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(
        title: Text('Track Mitra'),
      ),
      body: StreamBuilder<TrackingData>(
        stream: _trackingStream,
        builder: (context, snapshot) {
          if (snapshot.connectionState == ConnectionState.waiting) {
            return Center(child: CircularProgressIndicator());
          }

          if (snapshot.hasError) {
            return Center(child: Text('Error: ${snapshot.error}'));
          }

          if (!snapshot.hasData) {
            return Center(
              child: Column(
                mainAxisAlignment: MainAxisAlignment.center,
                children: [
                  CircularProgressIndicator(),
                  SizedBox(height: 16),
                  Text('Waiting for mitra to start journey...'),
                ],
              ),
            );
          }

          final tracking = snapshot.data!;

          return Column(
            children: [
              // Info Card
              Container(
                padding: EdgeInsets.all(16),
                color: Colors.blue.shade50,
                child: Column(
                  children: [
                    Text(
                      'Mitra: ${tracking.mitra.name}',
                      style: TextStyle(
                        fontSize: 18,
                        fontWeight: FontWeight.bold,
                      ),
                    ),
                    SizedBox(height: 8),
                    Text('Distance: ${tracking.distance.toStringAsFixed(0)}m'),
                    if (tracking.estimatedTime != null)
                      Text(
                        'ETA: ${tracking.estimatedTime! ~/ 60} min ${tracking.estimatedTime! % 60} sec',
                      ),
                    SizedBox(height: 8),
                    _buildStatusChip(tracking.status),
                  ],
                ),
              ),
              // Map
              Expanded(
                child: GoogleMap(
                  initialCameraPosition: CameraPosition(
                    target: LatLng(
                      tracking.user.latitude,
                      tracking.user.longitude,
                    ),
                    zoom: 15,
                  ),
                  markers: {
                    Marker(
                      markerId: MarkerId('user'),
                      position: LatLng(
                        tracking.user.latitude,
                        tracking.user.longitude,
                      ),
                      icon: BitmapDescriptor.defaultMarkerWithHue(
                        BitmapDescriptor.hueRed,
                      ),
                      infoWindow: InfoWindow(
                        title: 'Your Location',
                        snippet: tracking.user.address,
                      ),
                    ),
                    Marker(
                      markerId: MarkerId('mitra'),
                      position: LatLng(
                        tracking.mitra.currentLocation.latitude,
                        tracking.mitra.currentLocation.longitude,
                      ),
                      icon: BitmapDescriptor.defaultMarkerWithHue(
                        BitmapDescriptor.hueBlue,
                      ),
                      infoWindow: InfoWindow(
                        title: tracking.mitra.name,
                        snippet: 'Speed: ${tracking.mitra.currentLocation.speed.toStringAsFixed(1)} m/s',
                      ),
                    ),
                  },
                ),
              ),
            ],
          );
        },
      ),
    );
  }

  Widget _buildStatusChip(String status) {
    Color color;
    String text;

    switch (status) {
      case 'on_the_way':
        color = Colors.orange;
        text = 'On The Way';
        break;
      case 'arrived':
        color = Colors.green;
        text = 'Arrived';
        break;
      case 'completed':
        color = Colors.blue;
        text = 'Completed';
        break;
      default:
        color = Colors.grey;
        text = status;
    }

    return Chip(
      label: Text(text),
      backgroundColor: color,
      labelStyle: TextStyle(color: Colors.white),
    );
  }
}
```

---

## ✅ Implementation Checklist

### User App:
- [ ] Request location permissions
- [ ] Add geocoding for address input
- [ ] Call `/api/user/update-gps` after registration
- [ ] Create tracking screen with Google Maps
- [ ] Implement polling stream (5s interval)
- [ ] Display user marker (RED, FIXED)
- [ ] Display mitra marker (BLUE, MOVING)
- [ ] Show distance and ETA
- [ ] Add notification when mitra is close

### Mitra App:
- [ ] Request location permissions (including background)
- [ ] Start location service when journey begins
- [ ] Send updates every 5 seconds to `/api/mitra/tracking/update`
- [ ] Stop tracking when pickup completed
- [ ] Show distance to destination
- [ ] Alert when arrived (< 50m)

---

## 🐛 Troubleshooting

### Issue: Location not updating
**Solution:**
- Check GPS permissions granted
- Verify GPS is enabled on device
- Check bearer token is valid
- Verify schedule_id exists

### Issue: 403 Unauthorized
**Solution:**
- User must own the schedule
- Mitra must be assigned to the schedule
- Check authentication token

### Issue: 404 No tracking data
**Solution:**
- Mitra hasn't started journey yet
- No location updates sent yet
- Wait for mitra to call `/api/mitra/tracking/update`

### Issue: Distance calculation wrong
**Solution:**
- Ensure latitude/longitude in correct order
- Check coordinates are in decimal degrees
- Verify user GPS was saved correctly

---

**📅 Created:** December 18, 2025  
**🚀 Status:** Ready for Flutter Integration  
**📱 Tested:** Postman ✅

# Drug Search and Tracker API

A Laravel-based API service for drug information search and user-specific medication tracking. This service integrates with the National Library of Medicine's RxNorm APIs for drug data.

## Features

- **User Authentication**: Register and login endpoints with Laravel Sanctum
- **Drug Search**: Public endpoint to search for drugs using RxNorm API
- **Medication Tracking**: Users can add, view, and delete medications from their personal list
- **Rate Limiting**: Public search endpoint is rate-limited to prevent abuse
- **Caching**: RxNorm API responses are cached to improve performance
- **Comprehensive Tests**: Unit and feature tests with high coverage

## Requirements

- PHP >= 8.2
- Composer
- SQLite (default) or MySQL/PostgreSQL
- Laravel 12.x

## Installation

1. Clone the repository:
```bash
git clone <repository-url>
cd BackendAssessment
```

2. Install dependencies:
```bash
composer install
```

3. Copy environment file:
```bash
cp .env.example .env
```

4. Generate application key:
```bash
php artisan key:generate
```

5. Run migrations:
```bash
php artisan migrate
```

6. Start the development server:
```bash
php artisan serve
```

The API will be available at `http://localhost:8000`

## API Endpoints

### Base URL
```
http://localhost:8000/api
```

### Authentication Endpoints

#### Register User
- **Endpoint**: `POST /api/register`
- **Description**: Register a new user
- **Authentication**: Not required
- **Request Body**:
```json
{
    "name": "John Doe",
    "email": "john@example.com",
    "password": "password123"
}
```
- **Response** (201):
```json
{
    "message": "User registered successfully",
    "user": {
        "id": 1,
        "name": "John Doe",
        "email": "john@example.com"
    },
    "token": "1|xxxxxxxxxxxx"
}
```

#### Login User
- **Endpoint**: `POST /api/login`
- **Description**: Login and get authentication token
- **Authentication**: Not required
- **Request Body**:
```json
{
    "email": "john@example.com",
    "password": "password123"
}
```
- **Response** (200):
```json
{
    "message": "Login successful",
    "user": {
        "id": 1,
        "name": "John Doe",
        "email": "john@example.com"
    },
    "token": "1|xxxxxxxxxxxx"
}
```

#### Logout User
- **Endpoint**: `POST /api/logout`
- **Description**: Logout and invalidate current token
- **Authentication**: Required (Bearer token)
- **Headers**:
```
Authorization: Bearer {token}
```
- **Response** (200):
```json
{
    "message": "Logged out successfully"
}
```

### Public Drug Search Endpoint

#### Search Drugs
- **Endpoint**: `GET /api/drugs/search`
- **Description**: Search for drugs using RxNorm API (public, rate-limited)
- **Authentication**: Not required
- **Rate Limit**: 60 requests per minute per IP
- **Query Parameters**:
  - `drug_name` (required): The drug name to search for
- **Example**: `GET /api/drugs/search?drug_name=aspirin`
- **Response** (200):
```json
{
    "message": "Search completed successfully",
    "data": [
        {
            "rxcui": "123456",
            "drug_name": "Aspirin 325 MG Oral Tablet",
            "ingredient_base_names": ["Aspirin"],
            "dosage_form": ["Oral Tablet"]
        }
    ]
}
```

### User Medication Endpoints (Authenticated)

All endpoints below require authentication. Include the Bearer token in the Authorization header:
```
Authorization: Bearer {token}
```

#### Add Drug to Medication List
- **Endpoint**: `POST /api/medications`
- **Description**: Add a drug to user's medication list
- **Authentication**: Required
- **Request Body**:
```json
{
    "rxcui": "123456"
}
```
- **Response** (201):
```json
{
    "message": "Drug added successfully",
    "data": {
        "id": 1,
        "rxcui": "123456",
        "drug_name": "Aspirin 325 MG Oral Tablet",
        "base_names": ["Aspirin"],
        "dose_form_group_names": ["Oral Tablet"]
    }
}
```

#### Get User Medications
- **Endpoint**: `GET /api/medications`
- **Description**: Retrieve all drugs from user's medication list
- **Authentication**: Required
- **Response** (200):
```json
{
    "message": "Medications retrieved successfully",
    "data": [
        {
            "rxcui": "123456",
            "drug_name": "Aspirin 325 MG Oral Tablet",
            "base_names": ["Aspirin"],
            "dose_form_group_names": ["Oral Tablet"]
        }
    ]
}
```

#### Delete Drug from Medication List
- **Endpoint**: `DELETE /api/medications/{rxcui}`
- **Description**: Delete a drug from user's medication list
- **Authentication**: Required
- **URL Parameters**:
  - `rxcui`: The RxCUI ID of the drug to delete
- **Example**: `DELETE /api/medications/123456`
- **Response** (200):
```json
{
    "message": "Drug removed successfully"
}
```

## Error Responses

### Validation Errors (422)
```json
{
    "message": "The given data was invalid.",
    "errors": {
        "field_name": ["Error message"]
    }
}
```

### Unauthorized (401)
```json
{
    "message": "Unauthenticated."
}
```

### Not Found (404)
```json
{
    "message": "Invalid rxcui. Drug not found."
}
```

### Rate Limit Exceeded (429)
```json
{
    "message": "Too many requests. Please try again later."
}
```

## Testing

Run the test suite:
```bash
php artisan test
```

Run tests with coverage (requires Xdebug):
```bash
php artisan test --coverage
```

## Rate Limiting

The public drug search endpoint (`/api/drugs/search`) is rate-limited to:
- **60 requests per minute** per IP address
- Exceeding the limit returns a 429 status code

## Caching

RxNorm API responses are cached for **1 hour** to:
- Improve response times
- Reduce redundant API calls
- Minimize load on the RxNorm API

Cache keys:
- `rxnorm_search_{drug_name}` - Search results
- `rxnorm_details_{rxcui}` - Drug details
- `rxnorm_validate_{rxcui}` - Validation results
- `rxnorm_name_{rxcui}` - Drug names

## Database Schema

### users
- `id` (bigint)
- `name` (string)
- `email` (string, unique)
- `password` (hashed)
- `email_verified_at` (timestamp, nullable)
- `remember_token` (string, nullable)
- `created_at` (timestamp)
- `updated_at` (timestamp)

### user_medications
- `id` (bigint)
- `user_id` (foreign key to users)
- `rxcui` (string)
- `drug_name` (string)
- `base_names` (json)
- `dose_form_group_names` (json)
- `created_at` (timestamp)
- `updated_at` (timestamp)
- Unique constraint on (`user_id`, `rxcui`)

### personal_access_tokens
- Laravel Sanctum token storage

## RxNorm API Integration

This service integrates with the National Library of Medicine's RxNorm APIs:
- **getDrugs**: Search for drugs with tty=SBD
- **getRxcuiHistoryStatus**: Get drug details including base names and dose forms
- **getRxcuiProperties**: Get drug properties including name

Documentation: https://lhncbc.nlm.nih.gov/RxNav/APIs/RxNormAPIs.html

## Security

- Passwords are hashed using bcrypt
- API authentication via Laravel Sanctum tokens
- Rate limiting on public endpoints
- Input validation on all endpoints
- SQL injection protection via Eloquent ORM
- XSS protection via Laravel's built-in features

## License

MIT License

## Author

Developed as a take-home assessment for TAGS Backend Assessment

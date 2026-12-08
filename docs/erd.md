# Calajuan database (ERD)

Read from the live PostgreSQL schema (the migrations in `database/migrations`).
GitHub draws the diagram below. Laravel's own tables (sessions, cache, jobs,
password resets, API tokens, migrations) are left out.

```mermaid
erDiagram
    users ||--o{ destinations : "owns (owner_id)"
    users ||--o{ reviews : writes
    users ||--o{ favorites : saves
    users ||--o{ trip_plans : plans
    users ||--o| user_preferences : has
    users ||--o{ category_user : likes
    users ||--o{ interest_user : likes
    users ||--o| owner_verifications : "applies (one per owner)"
    users ||--o{ destination_changes : "suggests"

    categories ||--o{ destinations : groups
    categories ||--o{ category_user : ""
    categories ||--o{ owner_verifications : "business type"

    interests ||--o{ destination_interest : ""
    interests ||--o{ interest_user : ""

    destinations ||--o{ destination_interest : tagged
    destinations ||--o{ destination_images : "has photos"
    destinations ||--o{ destination_hours : "open on"
    destinations ||--o{ reviews : receives
    destinations ||--o{ favorites : "saved in"
    destinations ||--o{ destination_changes : "waiting edits"

    destination_changes ||--o{ destination_images : "new photos"

    users {
        bigint id PK
        varchar name
        varchar email UK
        varchar password "bcrypt hash"
        varchar role "user, owner, admin"
        varchar avatar_path "nullable"
        timestamp email_verified_at
    }

    categories {
        bigint id PK
        varchar name UK "unique, any case"
    }

    interests {
        bigint id PK
        varchar name UK "unique, any case"
        varchar color
    }

    destinations {
        bigint id PK
        bigint category_id FK "RESTRICT"
        bigint owner_id FK "nullable, SET NULL"
        varchar name
        text description
        varchar address
        numeric latitude
        numeric longitude
        varchar status "pending, approved, rejected"
        smallint price_level "nullable"
        int spend_min "pesos a person"
        int spend_max
        smallint visit_minutes
        boolean is_featured
        boolean is_hot
        boolean is_new
        varchar phone
        varchar email
        varchar website
        varchar facebook
        bigint reviewed_by FK "SET NULL"
    }

    destination_interest {
        bigint destination_id PK,FK "CASCADE"
        bigint interest_id PK,FK "CASCADE"
    }

    destination_images {
        bigint id PK
        bigint destination_id FK "CASCADE"
        bigint destination_change_id FK "nullable, CASCADE"
        varchar image_path "file in the photos bucket"
        boolean is_primary "one per place"
    }

    destination_hours {
        bigint id PK
        bigint destination_id FK "CASCADE"
        smallint day "0 Sunday to 6 Saturday"
        time opens_at
        time closes_at
    }

    destination_changes {
        bigint id PK
        bigint destination_id FK "CASCADE"
        bigint user_id FK "SET NULL"
        jsonb payload "the proposed values"
        varchar status "one pending per place"
        text rejection_reason
        bigint reviewed_by FK "SET NULL"
    }

    reviews {
        bigint id PK
        bigint user_id FK "CASCADE"
        bigint destination_id FK "CASCADE"
        smallint rating "1 to 5"
        text comment
    }

    favorites {
        bigint id PK
        bigint user_id FK "CASCADE"
        bigint destination_id FK "CASCADE"
        varchar note
        timestamp visited_at "null = want to go"
    }

    trip_plans {
        bigint id PK
        bigint user_id FK "CASCADE"
        varchar name
        json place_ids "stops in order"
        date starts_on
        varchar starts_at
        smallint length_minutes
        int budget
        smallint people
        varchar transport "tricycle, special, car, walk"
    }

    user_preferences {
        bigint id PK
        bigint user_id FK,UK "CASCADE"
        smallint max_price_level
        smallint max_distance_km
    }

    category_user {
        bigint id PK
        bigint user_id FK "CASCADE"
        bigint category_id FK "CASCADE"
    }

    interest_user {
        bigint id PK
        bigint user_id FK "CASCADE"
        bigint interest_id FK "CASCADE"
    }

    owner_verifications {
        bigint id PK
        bigint user_id FK,UK "CASCADE"
        bigint category_id FK "SET NULL"
        varchar business_name
        varchar business_phone
        varchar registration_number
        varchar document_path "file in the private bucket"
        varchar status "pending, approved, rejected"
        bigint reviewed_by FK "SET NULL"
    }
```

## Keys and rules worth knowing

| Rule | Where | Why |
|---|---|---|
| One review per person per place | unique `reviews (user_id, destination_id)` | Editing replaces your review instead of adding another |
| A place is saved once per person | unique `favorites (user_id, destination_id)` | The heart button toggles |
| One opening time per place per day | unique `destination_hours (destination_id, day)` | |
| One main photo per place | partial unique index `destination_images_one_primary_idx` | The cover photo is never ambiguous |
| One waiting edit per place | partial unique index `destination_changes_one_pending` | Owners can't stack edits for the admin |
| One verification per owner, one claim per business | unique `owner_verifications.user_id`, `owner_verifications_one_claim` | |
| Category and interest names are unique in any case | `lower(name)` unique indexes | "Cafe" and "cafe" can't both exist |
| A category in use can't be deleted | `destinations.category_id` **RESTRICT** | Places never lose their category |
| Deleting an account deletes its reviews, saves, plans, preferences | **CASCADE** from `users` | Nothing is left pointing at a missing person |
| Deleting an owner or admin keeps the places | **SET NULL** on `owner_id`, `reviewed_by` | The place stays listed |
| Deleting a place deletes its photos, hours, reviews and saves | **CASCADE** from `destinations` | |

Indexes also cover the common lookups: places by `status`, `category_id`, `owner_id`
and featured; reviews by place; plans by `(user_id, starts_on)`.

The average rating comes from a SQL function, `destination_avg_rating(destination_id)`.
Row level security is on for every table (see [supabase.md](supabase.md)).

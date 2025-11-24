# ATON PHP Examples

## Basic Usage

### Simple Encode/Decode

```php
<?php

require 'vendor/autoload.php';

use Aton\ATON;

$data = [
    'users' => [
        ['id' => 1, 'name' => 'Alice', 'email' => 'alice@example.com'],
        ['id' => 2, 'name' => 'Bob', 'email' => 'bob@example.com'],
    ]
];

// Encode
$aton = ATON::encode($data);
echo $aton;

// Decode
$decoded = ATON::decode($aton);
print_r($decoded);
```

### Using Encoder Class

```php
use Aton\Encoder;
use Aton\Decoder;
use Aton\Enums\CompressionMode;

$encoder = new Encoder(
    optimize: true,
    compression: CompressionMode::BALANCED
);

$decoder = new Decoder();

$data = [
    'products' => [
        ['sku' => 'LAPTOP-001', 'name' => 'Gaming Laptop', 'price' => 1299.99],
        ['sku' => 'MOUSE-001', 'name' => 'Wireless Mouse', 'price' => 49.99],
    ]
];

$aton = $encoder->encode($data);
$original = $decoder->decode($aton);
```

## Query Examples

### Filter by Condition

```php
use Aton\ATON;

$data = [
    'orders' => [
        ['id' => 1, 'customer' => 'Alice', 'total' => 150.00, 'status' => 'completed'],
        ['id' => 2, 'customer' => 'Bob', 'total' => 75.50, 'status' => 'pending'],
        ['id' => 3, 'customer' => 'Carol', 'total' => 200.00, 'status' => 'completed'],
        ['id' => 4, 'customer' => 'Dave', 'total' => 50.00, 'status' => 'cancelled'],
    ]
];

// Get completed orders over $100
$aton = ATON::encodeWithQuery($data, "orders WHERE status = 'completed' AND total > 100");
```

### Using QueryEngine

```php
use Aton\QueryEngine;

$engine = new QueryEngine();

// Parse query
$query = $engine->parse("orders WHERE total > 100 ORDER BY total DESC LIMIT 5");

// Execute
$results = $engine->execute($data, $query);

// Results: [order 3, order 1]
```

### Complex Queries

```php
// Multiple OR conditions
$query = $engine->parse(
    "products WHERE category IN ('Electronics', 'Computers') AND price BETWEEN 100 AND 1000"
);

// Pattern matching
$query = $engine->parse("users WHERE email LIKE '%@gmail.com'");

// Field selection with sorting
$query = $engine->parse(
    "employees SELECT id, name, salary WHERE department = 'Engineering' ORDER BY salary DESC"
);
```

## Streaming Examples

### Basic Streaming

```php
use Aton\StreamEncoder;
use Aton\Enums\CompressionMode;

$encoder = new StreamEncoder(chunkSize: 100);

$data = [
    'logs' => array_map(
        fn($i) => [
            'id' => $i,
            'timestamp' => date('Y-m-d H:i:s'),
            'message' => "Log entry $i"
        ],
        range(1, 10000)
    )
];

foreach ($encoder->streamEncode($data) as $chunk) {
    echo "Processing chunk {$chunk['chunkId']}/{$chunk['totalChunks']}\n";

    // Save to file
    file_put_contents(
        "output/chunk_{$chunk['chunkId']}.aton",
        $chunk['data']
    );
}
```

### API Upload with Progress

```php
use GuzzleHttp\Client;

$client = new Client(['base_uri' => 'https://api.example.com']);
$encoder = new StreamEncoder(chunkSize: 500);

foreach ($encoder->streamEncode($data) as $chunk) {
    $response = $client->post('/data/upload', [
        'json' => [
            'chunk_id' => $chunk['chunkId'],
            'total_chunks' => $chunk['totalChunks'],
            'data' => base64_encode($chunk['data']),
            'is_last' => $chunk['isLast']
        ]
    ]);

    if ($response->getStatusCode() !== 200) {
        throw new Exception("Upload failed at chunk {$chunk['chunkId']}");
    }

    // Progress callback
    $progress = $chunk['metadata']['progress'] * 100;
    echo "\rUploading: " . number_format($progress, 1) . "%";
}

echo "\nUpload complete!\n";
```

## Compression Statistics

```php
use Aton\Encoder;
use Aton\Enums\CompressionMode;

$data = [
    'articles' => [
        ['title' => 'Breaking News', 'category' => 'News', 'author' => 'John Smith'],
        ['title' => 'Tech Update', 'category' => 'Technology', 'author' => 'John Smith'],
        ['title' => 'Sports Recap', 'category' => 'Sports', 'author' => 'Jane Doe'],
        // ... many more
    ]
];

// Compare compression modes
foreach ([CompressionMode::FAST, CompressionMode::BALANCED, CompressionMode::ULTRA] as $mode) {
    $encoder = new Encoder(compression: $mode);
    $stats = $encoder->getCompressionStats($data);

    echo "{$mode->value}:\n";
    echo "  Tokens: {$stats['compressedTokens']}\n";
    echo "  Savings: " . number_format($stats['savingsPercent'], 1) . "%\n";
    echo "  Time: " . number_format($stats['encodingTimeMs'], 2) . "ms\n\n";
}
```

## Error Handling

```php
use Aton\ATON;
use Aton\Exceptions\ATONEncodingException;
use Aton\Exceptions\ATONDecodingException;
use Aton\Exceptions\ATONQueryException;

// Encoding errors
try {
    $aton = ATON::encode(['invalid' => 'not an array of records']);
} catch (ATONEncodingException $e) {
    echo "Encoding failed: " . $e->getMessage() . "\n";
}

// Decoding errors
try {
    $data = ATON::decode("invalid aton format");
} catch (ATONDecodingException $e) {
    echo "Decoding failed: " . $e->getMessage() . "\n";
}

// Query errors
try {
    $engine = new QueryEngine();
    $query = $engine->parse("invalid query syntax !!!");
} catch (ATONQueryException $e) {
    echo "Query failed: " . $e->getMessage() . "\n";
}
```

## Laravel Integration

### Service Provider

```php
// app/Providers/ATONServiceProvider.php

namespace App\Providers;

use Aton\Encoder;
use Aton\Decoder;
use Aton\Enums\CompressionMode;
use Illuminate\Support\ServiceProvider;

class ATONServiceProvider extends ServiceProvider
{
    public function register()
    {
        $this->app->singleton(Encoder::class, function () {
            return new Encoder(
                compression: CompressionMode::BALANCED,
                optimize: true
            );
        });

        $this->app->singleton(Decoder::class, function () {
            return new Decoder();
        });
    }
}
```

### Controller Usage

```php
// app/Http/Controllers/DataController.php

namespace App\Http\Controllers;

use Aton\Encoder;
use Aton\Decoder;
use Illuminate\Http\Request;

class DataController extends Controller
{
    public function __construct(
        private Encoder $encoder,
        private Decoder $decoder
    ) {}

    public function export()
    {
        $data = [
            'users' => User::all()->toArray()
        ];

        $aton = $this->encoder->encode($data);

        return response($aton)
            ->header('Content-Type', 'text/plain')
            ->header('Content-Disposition', 'attachment; filename="users.aton"');
    }

    public function import(Request $request)
    {
        $aton = $request->getContent();
        $data = $this->decoder->decode($aton);

        foreach ($data['users'] as $userData) {
            User::updateOrCreate(
                ['id' => $userData['id']],
                $userData
            );
        }

        return response()->json(['imported' => count($data['users'])]);
    }
}
```

## Symfony Integration

### Service Configuration

```yaml
# config/services.yaml
services:
    Aton\Encoder:
        arguments:
            $optimize: true
            $compression: !php/const Aton\Enums\CompressionMode::BALANCED

    Aton\Decoder:
        arguments:
            $validate: true
```

### Controller Usage

```php
// src/Controller/DataController.php

namespace App\Controller;

use Aton\Encoder;
use Aton\Decoder;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;

class DataController extends AbstractController
{
    public function __construct(
        private Encoder $encoder,
        private Decoder $decoder
    ) {}

    public function export(): Response
    {
        $data = ['products' => $this->getProducts()];
        $aton = $this->encoder->encode($data);

        return new Response($aton, 200, [
            'Content-Type' => 'text/plain',
            'Content-Disposition' => 'attachment; filename="products.aton"'
        ]);
    }
}
```

## Database Export

```php
use Aton\StreamEncoder;
use PDO;

$pdo = new PDO($dsn, $user, $password);
$encoder = new StreamEncoder(chunkSize: 1000);

// Stream from database
$stmt = $pdo->query("SELECT * FROM large_table");
$records = [];
$batchSize = 10000;

while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
    $records[] = $row;

    if (count($records) >= $batchSize) {
        foreach ($encoder->streamEncode(['records' => $records]) as $chunk) {
            file_put_contents('export.aton', $chunk['data'], FILE_APPEND);
        }
        $records = [];
    }
}

// Process remaining records
if (!empty($records)) {
    foreach ($encoder->streamEncode(['records' => $records]) as $chunk) {
        file_put_contents('export.aton', $chunk['data'], FILE_APPEND);
    }
}
```

## LLM API Integration

```php
use Aton\ATON;
use Aton\Enums\CompressionMode;

// Prepare context data for LLM
$context = [
    'documents' => [
        ['id' => 1, 'title' => 'Policy Document', 'content' => '...'],
        ['id' => 2, 'title' => 'Guidelines', 'content' => '...'],
    ]
];

// Encode with maximum compression
$aton = ATON::encode($context, compression: CompressionMode::ULTRA);

// Send to LLM API
$prompt = <<<PROMPT
Here is the context data in ATON format:

{$aton}

Based on this data, please answer the following question:
What are the main guidelines?
PROMPT;

$response = $llmClient->chat($prompt);
```

<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/../../src/db.php';

function respond(int $status, array $data): void
{
    http_response_code($status);
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

function readJsonBody(): array
{
    $raw = file_get_contents('php://input');
    $data = json_decode($raw ?: '', true);

    return is_array($data) ? $data : [];
}

function validateProduct(array $input): array
{
    $errors = [];

    // Validate name
    if (!isset($input['name']) || !is_string($input['name'])) {
        $errors['name'] = 'Name is required.';
    } else {
        $name = trim($input['name']);
        $length = preg_match_all('/./us', $name);

        if ($name === '' || $length === false || $length > 100) {
            $errors['name'] = 'Name must be between 1 and 100 characters.';
        }
    }

    // Validate price
    if (
        !array_key_exists('price', $input) ||
        (!is_int($input['price']) && !is_float($input['price'])) ||
        !is_finite((float) ($input['price'] ?? 0)) ||
        (float) $input['price'] < 0
    ) {
        $errors['price'] = 'Price must be a number greater than or equal to 0.';
    }

    // Validate stock
    $stock = $input['stock'] ?? 0;

    if (!is_int($stock) || $stock < 0) {
        $errors['stock'] = 'Stock must be an integer greater than or equal to 0.';
    }

    if (!empty($errors)) {
        return [null, $errors];
    }

    return [[
        'name' => trim($input['name']),
        'price' => (float) $input['price'],
        'stock' => $stock
    ], []];
}

function getId(): ?int
{
    if (!isset($_GET['id']) || is_array($_GET['id'])) {
        return null;
    }

    $id = (string) $_GET['id'];

    if (!ctype_digit($id) || (int) $id < 1) {
        return null;
    }

    return (int) $id;
}

try {
    $pdo = db();
    $method = $_SERVER['REQUEST_METHOD'];
    $idProvided = array_key_exists('id', $_GET);
    $id = getId();

    // GET: Retrieve all products or one product
    if ($method === 'GET') {

        if ($idProvided) {
            if ($id === null) {
                respond(404, ['error' => 'not found']);
            }

            $stmt = $pdo->prepare(
                'SELECT id, name, price, stock FROM products WHERE id = :id'
            );

            $stmt->execute([':id' => $id]);
            $product = $stmt->fetch();

            if (!$product) {
                respond(404, ['error' => 'not found']);
            }

            respond(200, $product);
        }

        $stmt = $pdo->prepare(
            'SELECT id, name, price, stock FROM products ORDER BY id'
        );

        $stmt->execute();

        respond(200, $stmt->fetchAll());
    }

    // POST: Create a new product
    if ($method === 'POST') {

        $input = readJsonBody();
        [$product, $errors] = validateProduct($input);

        if (!empty($errors)) {
            respond(422, [
                'error' => 'validation',
                'fields' => $errors
            ]);
        }

        $stmt = $pdo->prepare(
            'INSERT INTO products (name, price, stock)
             VALUES (:name, :price, :stock)'
        );

        $stmt->execute([
            ':name' => $product['name'],
            ':price' => $product['price'],
            ':stock' => $product['stock']
        ]);

        $newId = (int) $pdo->lastInsertId();

        $stmt = $pdo->prepare(
            'SELECT id, name, price, stock FROM products WHERE id = :id'
        );

        $stmt->execute([':id' => $newId]);

        respond(201, $stmt->fetch());
    }

    // PUT: Update an existing product
    if ($method === 'PUT') {

        if ($id === null) {
            respond(404, ['error' => 'not found']);
        }

        $check = $pdo->prepare(
            'SELECT id FROM products WHERE id = :id'
        );

        $check->execute([':id' => $id]);

        if (!$check->fetch()) {
            respond(404, ['error' => 'not found']);
        }

        $input = readJsonBody();
        [$product, $errors] = validateProduct($input);

        if (!empty($errors)) {
            respond(422, [
                'error' => 'validation',
                'fields' => $errors
            ]);
        }

        $stmt = $pdo->prepare(
            'UPDATE products
             SET name = :name, price = :price, stock = :stock
             WHERE id = :id'
        );

        $stmt->execute([
            ':name' => $product['name'],
            ':price' => $product['price'],
            ':stock' => $product['stock'],
            ':id' => $id
        ]);

        $stmt = $pdo->prepare(
            'SELECT id, name, price, stock FROM products WHERE id = :id'
        );

        $stmt->execute([':id' => $id]);

        respond(200, $stmt->fetch());
    }

    // DELETE: Delete a product
    if ($method === 'DELETE') {

        if ($id === null) {
            respond(404, ['error' => 'not found']);
        }

        $stmt = $pdo->prepare(
            'DELETE FROM products WHERE id = :id'
        );

        $stmt->execute([':id' => $id]);

        if ($stmt->rowCount() === 0) {
            respond(404, ['error' => 'not found']);
        }

        respond(200, ['deleted' => true]);
    }

    // Unsupported HTTP method
    header('Allow: GET, POST, PUT, DELETE');

    respond(405, ['error' => 'method not allowed']);

} catch (Throwable $e) {

    respond(500, ['error' => 'server error']);

}

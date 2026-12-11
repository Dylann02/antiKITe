# AGENTS — PDO models (`App\Model`)

Read root [AGENTS.md](../../AGENTS.md) first. Security-sensitive database rules
are in [SECURITY.md](../../SECURITY.md).

## Pattern

Models are plain PHP classes that receive the shared PDO connection through the
constructor. Use one class per table or cohesive query responsibility, with
explicit SQL and prepared statements:

```php
class DepartModel
{
    /** @var PDO */
    private $db;

    public function __construct(PDO $db)
    {
        $this->db = $db;
    }

    /**
     * @return array<string,mixed>|false
     */
    public function findById(int $id)
    {
        $stmt = $this->db->prepare('SELECT * FROM depart WHERE id_depart = :id');
        $stmt->execute(['id' => $id]);
        return $stmt->fetch(PDO::FETCH_ASSOC);
    }
}
```

Keep all SQL in models, bind every value originating from a request, and return
rows using `PDO::FETCH_ASSOC`. Use PHPDoc for non-trivial array shapes.
Controllers receive the shared connection by dependency injection and construct
the model they need. Do not fetch a global connection from `Flight::db()`.

`flight\database\SimplePdo` extends `PDO`, so it can be injected into model
constructors typed as `PDO`. The actual shared connection is created in
`app/config/services.php`.

## Do not

- Extend `flight\ActiveRecord` or add another ORM.
- Put SQL in controllers or interpolate user input into SQL.
- Create domain service wrappers around single model calls.
- Create schema changes in model constructors; use timestamped SQL migrations.

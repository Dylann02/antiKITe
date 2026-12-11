<?php

declare(strict_types=1);

namespace App\Controller;

use App\Model\PostModel;
use flight\database\SimplePdo;
use flight\Engine;

/**
 * Example read controller using a PDO model.
 * Run `php runway migrate` first so the posts table exists.
 */
class PostController
{
    /** @var Engine */
    private $app;

    /** @var SimplePdo */
    private $db;

    /**
     * @param Engine $app
     */
    public function __construct(Engine $app, SimplePdo $db)
    {
        $this->app = $app;
        $this->db = $db;
    }

    public function index(): void
    {
        $this->app->render('posts/index', [
            'posts' => (new PostModel($this->db))->findAll(),
        ]);
    }

    /**
     * @param string|int $id
     */
    public function show($id): void
    {
        $post = (new PostModel($this->db))->findById((int) $id);
        if ($post === false) {
            $this->app->halt(404, 'Post not found');
            return;
        }

        $this->app->render('posts/show', [
            'post' => $post,
        ]);
    }

    public function apiIndex(): void
    {
        $this->app->json((new PostModel($this->db))->findAll(), 200, true, 'utf-8', JSON_PRETTY_PRINT);
    }

    /**
     * @param string|int $id
     */
    public function apiShow($id): void
    {
        $post = (new PostModel($this->db))->findById((int) $id);
        if ($post === false) {
            $this->app->json(['error' => 'Post not found'], 404);
            return;
        }

        $this->app->json($post, 200, true, 'utf-8', JSON_PRETTY_PRINT);
    }
}

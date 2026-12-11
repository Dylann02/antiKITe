<?php

declare(strict_types=1);

namespace App\Controller;

use App\Model\AdminDashboardModel;

class AdminController extends BaseController
{
    public function index(): void
    {
        $this->renderPage(
            'shop/admin',
            'admin',
            (new AdminDashboardModel($this->db))->getOverview()
        );
    }
}

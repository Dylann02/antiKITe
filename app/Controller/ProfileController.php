<?php

declare(strict_types=1);

namespace App\Controller;

use App\Model\UserModel;

class ProfileController extends BaseController
{
    public function show(): void
    {
        $userId = $this->requireUserId();
        if ($userId === null) {
            return;
        }

        $profile = (new UserModel($this->db))->findProfileById($userId);
        if ($profile === null) {
            $this->app->halt(404, 'Profil introuvable.');
            return;
        }

        $successMessage = $this->session->get('profile_flash');
        if (is_string($successMessage)) {
            $this->session->delete('profile_flash');
        }

        $this->renderPage('profile/show', 'profil', [
            'profile' => $profile,
            'successMessage' => is_string($successMessage) ? $successMessage : null,
        ]);
    }

    public function edit(): void
    {
        $userId = $this->requireUserId();
        if ($userId === null) {
            return;
        }

        $profile = (new UserModel($this->db))->findProfileById($userId);
        if ($profile === null) {
            $this->app->halt(404, 'Profil introuvable.');
            return;
        }

        $errorMessage = $this->session->get('profile_error');
        if (is_string($errorMessage)) {
            $this->session->delete('profile_error');
        }

        $this->renderPage('profile/edit', 'profil', [
            'profile' => $profile,
            'errorMessage' => is_string($errorMessage) ? $errorMessage : null,
        ]);
    }

    public function update(): void
    {
        $userId = $this->requireUserId();
        if ($userId === null || !$this->requireValidCsrfToken()) {
            return;
        }

        $firstName = $this->requestString($this->app->request()->data->prenom ?? null);
        $lastName = $this->requestString($this->app->request()->data->nom ?? null);
        $email = strtolower($this->requestString($this->app->request()->data->email ?? null));
        $phone = $this->requestString($this->app->request()->data->telephone ?? null);

        if (
            $firstName === ''
            || $lastName === ''
            || strlen($firstName) > 100
            || strlen($lastName) > 100
            || filter_var($email, FILTER_VALIDATE_EMAIL) === false
            || strlen($email) > 254
            || strlen($phone) > 32
        ) {
            $this->session->set('profile_error', 'Vérifiez votre prénom, votre nom, votre email et votre téléphone.');
            $this->app->redirect($this->config->baseUrl() . 'profil/modifier');
            return;
        }

        $users = new UserModel($this->db);
        if ($users->findProfileById($userId) === null) {
            $this->app->halt(404, 'Profil introuvable.');
            return;
        }
        if (!$users->updateProfile($userId, $firstName, $lastName, $email, $phone !== '' ? $phone : null)) {
            $this->session->set('profile_error', 'Cette adresse email est déjà utilisée.');
            $this->app->redirect($this->config->baseUrl() . 'profil/modifier');
            return;
        }

        $authUser = $this->session->get('auth_user');
        if (is_array($authUser)) {
            $authUser['name'] = trim($firstName . ' ' . $lastName);
            $authUser['email'] = $email;
            $this->session->set('auth_user', $authUser);
        }

        $this->session->set('profile_flash', 'Votre profil a été mis à jour.');
        $this->app->redirect($this->config->baseUrl() . 'profil');
    }
}
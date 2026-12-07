# GitHub Issue Form

A local Laravel 13 proof of concept. The form sends the title and description to one private GitHub repository through a manager-owned GitHub App. If selected, the category appears at the top of the issue body. The request omits GitHub labels, so the repository needs no label setup. Laravel uses file-backed sessions and requires no database or frontend build.

## Install locally

Use PHP 8.3 or later with OpenSSL and the extensions required by Laravel and PHPUnit, plus Composer 2. Composer needs access to Packagist and the package download hosts on the first install.

From the project directory, run:

```sh
composer install
umask 077
cp .env.example .env
php artisan key:generate
```

Run these setup commands once. Keep the generated `APP_KEY` when editing `.env` later. [Laravel 13 PHP requirements](https://laravel.com/php/docs/13.x/releases)

## Configure the manager’s GitHub App

1. Have the manager register the app under the GitHub account that owns the repository. For an organization repository, use the organization's settings and have an organization owner install the app. In **Developer settings → GitHub Apps**, choose **New GitHub App**. Enter a unique name and a homepage URL, such as the repository URL. Leave the callback URL blank, disable the webhook, and select **Only on this account**. [Register a GitHub App](https://docs.github.com/en/apps/creating-github-apps/registering-a-github-app/registering-a-github-app)
2. Under **Repository permissions**, set **Issues** to **Read and write**. Create the app and copy its numeric **App ID** from its settings.
3. In the app settings, open **Credentials → Key pairs** and download a private key. Store the PEM outside the project and its public directory, with access limited to the local account running PHP. For example, after moving the downloaded file to your chosen location, run `chmod 600 /absolute/path/to/github-app.pem`. [Manage GitHub App private keys](https://docs.github.com/en/apps/creating-github-apps/authenticating-with-a-github-app/managing-private-keys-for-github-apps)
4. In the app settings, select **Install App**. Choose the account that owns the repository, select **Only select repositories**, and grant access to the one target repository. Open the installation's **Configure** page under the account's installed GitHub Apps. Copy the number after `/installations/` in that page's URL. Make sure **Issues** is enabled in the repository settings. [Install your own GitHub App](https://docs.github.com/en/apps/using-github-apps/installing-your-own-github-app)
5. Edit the local `.env` with the actual repository owner, repository name, numeric IDs, and absolute PEM path. Keep `APP_DEBUG=false`.

   ```dotenv
   GITHUB_OWNER=your-repo-owner
   GITHUB_REPOSITORY=your-private-repo
   GITHUB_APP_ID=your-numeric-app-id
   GITHUB_INSTALLATION_ID=your-numeric-installation-id
   GITHUB_PRIVATE_KEY_PATH="/absolute/path/to/github-app.pem"
   ```

Laravel signs a short-lived JWT with the PEM, exchanges it for an installation token scoped to the configured repository and Issues permission, and then posts the issue with that token. All GitHub authentication stays on the server. GitHub App installation authentication is the preferred approach for the eventual client-facing product because the app can act on the installed repository with scoped permissions and short-lived tokens. [GitHub App installation tokens](https://docs.github.com/en/apps/creating-github-apps/authenticating-with-a-github-app/generating-an-installation-access-token-for-a-github-app)

## Run and verify

```sh
php artisan config:clear
php artisan serve --host=127.0.0.1 --port=8000
```

Open <http://127.0.0.1:8000/>.

- **Live success**. With the manager’s permission, submit a title such as `Local integration test` and a short description. Look for **Issue created successfully** and an issue number. Open the link using a browser account that can view the private repository and confirm the content under **Issues**. This creates a real issue.
- **Live API failure**. Temporarily set `GITHUB_REPOSITORY` to a name that does not exist in the installation. With the other settings valid, the GitHub token request should fail. Restart the server with the commands above, submit the form, and verify that you see a friendly failure message and your original input. Look in `storage/logs/laravel.log` for the failed API step and HTTP status. Restore the correct repository name and restart the server afterward.
- **Mocked API tests**. Run the following commands to check form validation, successful creation, GitHub's rejection of an issue request, and GitHub's rejection of an installation-token request. The tests use a temporary RSA key and fake all GitHub requests.

```sh
php artisan config:clear
composer test
```

## Deploy to Vercel

1. In the Vercel project settings, set the root directory to the directory containing `composer.json` and `vercel.json`. Select the **Other** framework preset and disable any custom build or output directory overrides. The checked-in configuration routes requests through the community PHP 8.4 function. Its build installs Composer dependencies. [Vercel community runtimes](https://vercel.com/docs/functions/runtimes)
2. Enable [Vercel Deployment Protection](https://vercel.com/docs/deployment-protection) on every deployment that receives GitHub credentials. Use a protected preview if your plan does not cover the production URL. The form lets anyone who can reach it submit issues.
3. In **Settings → Environment Variables**, add `APP_KEY`, `APP_URL`, `GITHUB_OWNER`, `GITHUB_REPOSITORY`, `GITHUB_APP_ID`, `GITHUB_INSTALLATION_ID`, and `GITHUB_PRIVATE_KEY` in the protected environment. Generate a fresh app key locally with `php artisan key:generate --show`. Set `APP_URL` to your deployed HTTPS URL. Paste the entire multiline PEM including its BEGIN and END lines into `GITHUB_PRIVATE_KEY` as a sensitive variable. A local PEM path cannot be read by Vercel.
4. Redeploy and open `/`. The browser should show the form. Follow the live success test above once access is protected and credentials are configured. GitHub diagnostics appear in the Vercel function logs.

Vercel uses encrypted cookie sessions so form results can survive a redirect across function instances. Use short descriptions when testing failed submissions, since browsers limit the amount of draft text the session cookie can preserve.

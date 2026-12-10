<?php
declare(strict_types=1);

namespace Dueclic\Emailchef\Model;

use GuzzleHttp\Client;
use GuzzleHttp\Exception\GuzzleException;
use Magento\Framework\Exception\LocalizedException;
use Psr\Log\LoggerInterface;

class Api
{
    private const BASE_URL = 'https://app.emailchef.com/apps/api/v1';

    public function __construct(private Settings $settings, private Client $client, private LoggerInterface $logger)
    {
    }

    private function request(int $website, string $method, string $path, array $data = []): array
    {
        $key = $this->settings->value($website, 'consumer_key');
        $secret = $this->settings->value($website, 'consumer_secret');
        if ($key === '' || $secret === '') {
            throw new LocalizedException(__('Save the Emailchef consumer key and secret first.'));
        }
        $options = [
            'headers' => [
                'consumerKey' => $key, 'consumerSecret' => $secret,
                'Accept' => 'application/json', 'User-Agent' => 'Emailchef for Magento 2',
            ],
            'allow_redirects' => false, 'http_errors' => false, 'connect_timeout' => 5, 'timeout' => 30,
        ];
        if ($data) {
            $options[$method === 'GET' ? 'query' : 'json'] = $data;
        }
        try {
            $response = $this->client->request($method, self::BASE_URL . $path, $options);
        } catch (GuzzleException $e) {
            throw new LocalizedException(__('Could not reach Emailchef.'));
        }
        $status = $response->getStatusCode();
        if ($status < 200 || $status >= 300) {
            throw new LocalizedException(__('Emailchef returned HTTP %1.', $status));
        }
        $result = json_decode((string)$response->getBody(), true);
        if (!is_array($result) || (isset($result['status']) && strtolower((string)$result['status']) === 'error')) {
            throw new LocalizedException(__('Unexpected response from Emailchef.'));
        }
        return $result;
    }

    public function requiresConfirmation(int $website): bool
    {
        $account = $this->request($website, 'GET', '/accounts/current', ['with_policy_details' => 1]);
        if (isset($account['policy_details']['single_optin'])) {
            return !filter_var($account['policy_details']['single_optin'], FILTER_VALIDATE_BOOLEAN);
        }
        if (!isset($account['mode'])) {
            throw new LocalizedException(__('Emailchef did not return the account policy.'));
        }
        return strtolower((string)$account['mode']) !== 'premium';
    }

    public function lists(int $website): array
    {
        $lists = [];
        do {
            $page = $this->request($website, 'GET', '/lists', ['offset' => count($lists), 'limit' => 100]);
            if (!array_is_list($page)) {
                throw new LocalizedException(__('Unexpected mailing list response.'));
            }
            $previous = count($lists);
            foreach ($page as $list) {
                if (isset($list['id'], $list['name'])) {
                    $lists[(int)$list['id']] = (string)$list['name'];
                }
            }
        } while (count($page) === 100 && count($lists) > $previous);
        return $lists;
    }

    public function createList(int $website, string $name, string $url): int
    {
        $result = $this->request($website, 'POST', '/lists', ['instance_in' => [
            'list_name' => $name, 'integrations' => [['integration_id' => 1, 'website' => $url]],
        ]]);
        $this->checkStatus($result);
        $id = (int)($result['list_id'] ?? $result['id'] ?? 0);
        if (!$id) {
            throw new LocalizedException(__('Emailchef did not return a list ID.'));
        }
        return $id;
    }

    public function prepare(int $website, int $list, string $url): void
    {
        $fields = $this->request($website, 'GET', "/lists/$list/customfields");
        if (!array_is_list($fields)) {
            throw new LocalizedException(__('Unable to load Emailchef custom fields.'));
        }
        $existing = array_column($fields, 'place_holder');
        foreach (Fields::definitions() as $placeholder => $definition) {
            if (!in_array($placeholder, $existing, true)) {
                $this->checkStatus($this->request($website, 'POST', "/lists/$list/customfields", [
                    'instance_in' => ['place_holder' => $placeholder] + $definition,
                ]));
            }
        }
        $integrations = $this->request($website, 'GET', "/lists/$list/integrations");
        if (!array_is_list($integrations)) {
            throw new LocalizedException(__('Unable to load Emailchef integrations.'));
        }
        foreach ($integrations as $integration) {
            if ((int)($integration['id'] ?? 0) === 1 && rtrim($integration['website'] ?? '', '/') === rtrim($url, '/')) {
                return;
            }
        }
        $this->checkStatus($this->request($website, 'POST', '/integrations', ['instance_in' => [
            'list_id' => $list, 'integration_id' => 1, 'website' => $url,
        ]]));
    }

    private function checkStatus(array $result): void
    {
        if (($result['status'] ?? '') !== 'OK') {
            throw new LocalizedException(__('Emailchef did not confirm the operation.'));
        }
    }

    public function import(int $website, int $list, array $contacts): void
    {
        $rows = [];
        foreach ($contacts as $contact) {
            $row = [];
            foreach ($contact as $placeholder => $value) {
                $row[] = ['placeholder' => $placeholder, 'value' => $value];
            }
            $rows[] = $row;
        }
        $result = $this->request($website, 'POST', "/lists/$list/import", ['instance_in' => [
            'contacts' => $rows, 'notification_link' => '',
        ]]);
        if (!empty($result['validation_errors'])) {
            throw new LocalizedException(__('Emailchef rejected %1 contacts. Check the list fields.',
                count((array)$result['validation_errors'])));
        }
        if (!empty($result['validation_warnings'])) {
            $this->logger->warning('Emailchef import validation warnings', [
                'website' => $website, 'list' => $list, 'warnings' => count((array)$result['validation_warnings']),
            ]);
        }
        if (array_key_exists('contacts', $result) || array_key_exists('id', $result)) {
            if (!empty($result['id']) && is_scalar($result['id']) && is_numeric($result['contacts'] ?? null)
                && (int)$result['contacts'] === count($rows) && is_array($result['validation_errors'] ?? null)) {
                return;
            }
            throw new LocalizedException(__('Emailchef did not accept the complete batch.'));
        }
        $this->checkStatus($result);
    }
}

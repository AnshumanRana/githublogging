<?php

namespace App\Http\Controllers;

use App\Services\GitHubIssues;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class IssueController
{
    public function store(Request $request, GitHubIssues $github): RedirectResponse
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:256', 'not_regex:/[\r\n]/'],
            'description' => ['required', 'string', 'max:60000'],
            'category' => ['nullable', 'string', Rule::in(['Bug', 'Feature request', 'Other'])],
        ], [
            'title.not_regex' => 'Enter the title on a single line.',
        ]);

        $body = $data['description'];
        if (isset($data['category'])) {
            $body = "Category: {$data['category']}\n\n".$body;
        }

        $issue = $github->create($data['title'], $body);

        if ($issue === null) {
            return to_route('issue.form')->withInput($data)->with(
                'failure',
                'We couldn’t confirm that GitHub created the issue. Check the repository before resubmitting.',
            );
        }

        return to_route('issue.form')->with('createdIssue', $issue);
    }
}

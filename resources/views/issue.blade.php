<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Report a problem</title>
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; background: #f4f6f8; color: #182230; font: 1rem/1.5 system-ui, sans-serif; }
        main { max-width: 38rem; margin: 3rem auto; padding: clamp(1rem, 5vw, 2rem); background: white; border: 1px solid #dce2e8; border-radius: .75rem; }
        h1 { margin: 0 0 1.5rem; font-size: 1.75rem; }
        label { display: block; font-weight: 600; margin-top: 1rem; }
        input, textarea, select { width: 100%; margin-top: .25rem; padding: .6rem; border: 1px solid #788596; border-radius: .35rem; font: inherit; }
        textarea { resize: vertical; }
        button { margin-top: 1.5rem; padding: .65rem 1.2rem; border: 0; border-radius: .35rem; background: #1748a0; color: white; font: inherit; font-weight: 600; cursor: pointer; }
        .error { color: #9d2525; }
        .notice { padding: .75rem; border: 1px solid currentColor; border-radius: .35rem; overflow-wrap: anywhere; }
        .success { color: #215d35; }
        .success a { color: inherit; }
        @media (max-width: 42rem) { main { margin: 1rem; } }
    </style>
</head>
<body>
    <main>
        <h1>Report a problem</h1>

        @if ($issue = session('createdIssue'))
            <p class="notice success" role="status">
                Issue created successfully. <a href="{{ $issue['url'] }}">Open issue #{{ $issue['number'] }} on GitHub</a>
            </p>
        @endif

        @if (session('failure'))
            <p class="notice error" role="alert">{{ session('failure') }}</p>
        @endif

        <form method="POST" action="{{ route('issue.store') }}">
            @csrf

            <label for="title">Problem title</label>
            <input id="title" name="title" type="text" required maxlength="256"
                value="{{ is_string(old('title')) ? old('title') : '' }}"
                @error('title') aria-invalid="true" aria-describedby="title-error" @enderror>
            @error('title')
                <div id="title-error" class="error">{{ $message }}</div>
            @enderror

            <label for="description">Problem description</label>
            <textarea id="description" name="description" rows="7" required maxlength="60000"
                @error('description') aria-invalid="true" aria-describedby="description-error" @enderror>{{ is_string(old('description')) ? old('description') : '' }}</textarea>
            @error('description')
                <div id="description-error" class="error">{{ $message }}</div>
            @enderror

            <label for="category">Category (optional)</label>
            <select id="category" name="category"
                @error('category') aria-invalid="true" aria-describedby="category-error" @enderror>
                <option value="">Choose a category</option>
                @foreach (['Bug', 'Feature request', 'Other'] as $category)
                    <option value="{{ $category }}" @selected(old('category') === $category)>{{ $category }}</option>
                @endforeach
            </select>
            @error('category')
                <div id="category-error" class="error">{{ $message }}</div>
            @enderror

            <button type="submit">Submit</button>
        </form>
    </main>
</body>
</html>

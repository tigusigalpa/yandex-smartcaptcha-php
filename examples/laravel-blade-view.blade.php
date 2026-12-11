{{-- resources/views/contact.blade.php --}}
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Contact Form - Laravel SmartCaptcha</title>
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <style>
        body {
            font-family: Arial, sans-serif;
            max-width: 600px;
            margin: 50px auto;
            padding: 20px;
        }
        .form-group {
            margin-bottom: 15px;
        }
        label {
            display: block;
            margin-bottom: 5px;
            font-weight: bold;
        }
        input, textarea {
            width: 100%;
            padding: 8px;
            border: 1px solid #ddd;
            border-radius: 4px;
        }
        .error {
            color: red;
            font-size: 14px;
            margin-top: 5px;
        }
        .success {
            color: green;
            padding: 10px;
            background-color: #d4edda;
            border: 1px solid #c3e6cb;
            border-radius: 4px;
            margin-bottom: 20px;
        }
        button {
            background-color: #4CAF50;
            color: white;
            padding: 10px 20px;
            border: none;
            border-radius: 4px;
            cursor: pointer;
            font-size: 16px;
        }
        button:hover {
            background-color: #45a049;
        }
        .captcha-container {
            margin: 20px 0;
        }
    </style>
</head>
<body>
    <h1>Contact Form</h1>

    @if(session('success'))
        <div class="success">
            {{ session('success') }}
        </div>
    @endif

    @if($errors->any())
        <div class="error">
            <ul>
                @foreach($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <form id="contact-form" method="POST" action="{{ route('contact.submit') }}">
        @csrf

        <div class="form-group">
            <label for="name">Name:</label>
            <input
                type="text"
                id="name"
                name="name"
                value="{{ old('name') }}"
                required
            >
            @error('name')
                <div class="error">{{ $message }}</div>
            @enderror
        </div>

        <div class="form-group">
            <label for="email">Email:</label>
            <input
                type="email"
                id="email"
                name="email"
                value="{{ old('email') }}"
                required
            >
            @error('email')
                <div class="error">{{ $message }}</div>
            @enderror
        </div>

        <div class="form-group">
            <label for="message">Message:</label>
            <textarea
                id="message"
                name="message"
                rows="5"
                required
            >{{ old('message') }}</textarea>
            @error('message')
                <div class="error">{{ $message }}</div>
            @enderror
        </div>

        <!-- SmartCaptcha Widget -->
        <div class="captcha-container">
            <div id="captcha-container" data-sitekey="{{ $clientKey }}" data-invisible="false"></div>
            <p id="captcha-feedback" role="status"></p>
            @error('smart-token')
                <div class="error">{{ $message }}</div>
            @enderror
        </div>

        <button type="submit">Send Message</button>
    </form>

    <script>
        window.renderSmartCaptcha = function () {
            const form = document.getElementById('contact-form');
            const container = document.getElementById('captcha-container');
            const feedback = document.getElementById('captcha-feedback');
            const captcha = window.smartCaptcha;
            const invisible = container.dataset.invisible === 'true';
            let submitting = false;

            const widget = captcha.render(container, {
                sitekey: container.dataset.sitekey,
                invisible,
                callback() {
                    feedback.textContent = '';
                    if (invisible) {
                        form.requestSubmit();
                    }
                },
            });

            captcha.subscribe(widget, 'token-expired', () => {
                captcha.reset(widget);
                feedback.textContent = 'Verification expired. Please complete it again.';
            });
            captcha.subscribe(widget, 'network-error', () => {
                feedback.textContent = 'Verification is temporarily unavailable.';
            });

            form.addEventListener('submit', (event) => {
                if (submitting) {
                    event.preventDefault();
                    return;
                }
                if (captcha.getResponse(widget)) {
                    submitting = true;
                    return;
                }
                event.preventDefault();
                if (invisible) {
                    captcha.execute(widget);
                } else {
                    feedback.textContent = 'Please complete the CAPTCHA.';
                }
            });
        };
    </script>
    <script defer src="https://smartcaptcha.cloud.yandex.ru/captcha.js?render=onload&amp;onload=renderSmartCaptcha"></script>
</body>
</html>

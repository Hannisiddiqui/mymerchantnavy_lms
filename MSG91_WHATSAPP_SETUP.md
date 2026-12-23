# Turn on WhatsApp OTP with MSG91

The MSG91 option is now in LMS admin, under Student Login Settings.

## 1. In MSG91

1. Sign in at msg91.com and finish KYC.
2. Open **WhatsApp** and connect your business number. A number already used in the WhatsApp app may need to be moved; ask MSG91 before you connect it.
3. Create a template:
   - Category: **Authentication**
   - Language: **English** (`en`)
   - Button: **Copy code**
   - Name: something simple, for example `login_otp`
4. Wait until the template shows **Approved**.
5. Add balance to the wallet.
6. Copy your **AuthKey** (account menu, AuthKey). Treat it like a password.

## 2. In LMS admin

Open **Student Login Settings** and fill in:

| Field | What to enter |
|---|---|
| SMS / OTP Delivery Provider | MSG91 WhatsApp OTP |
| SMS / WhatsApp API Key or Access Token | your AuthKey |
| Sender ID / WhatsApp Phone Number ID | your WhatsApp number with 91, for example 91XXXXXXXXXX |
| Template ID / Approved WhatsApp Template | the exact template name |

Press **Save**.

## 3. Test

Request a code for **your own** mobile number. It should arrive on WhatsApp within a minute. Then enter it and check that you are signed in.

Email login keeps working the whole time.

## If no message arrives

- Template not yet approved, or its name is typed differently.
- Template language is not `en` (for example `en_US`): the server setting `MSG91_WHATSAPP_LANGUAGE` must match it.
- MSG91 sample code for your template shows a **namespace**: add it to the server as `MSG91_WHATSAPP_NAMESPACE`.
- No wallet balance.
- MSG91 has IP security on for the AuthKey: add the server's IP or turn it off.
- Check the message status in MSG91's WhatsApp logs.

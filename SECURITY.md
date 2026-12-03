# Security Policy

## Supported versions

Venusian is pre-1.0. No 0.x release receives security fixes or advisories; fixes land in the
next release line. Security support starts with 1.0.

| Version | Security fixes |
|---------|----------------|
| < 1.0   | No             |

## Reporting a vulnerability

Please don't open a public issue for a security problem.

Report it privately through GitHub: the **Report a vulnerability** button on this repository's
**Security** tab. If that isn't available, email **info@projectsaturnstudios.com**.

Include what you found, the affected version, and steps to reproduce. Reports are read and
weighed for the release line in development; before 1.0 there is no response-time commitment.

## Security model

- A shader's code is the caller's, compiled by Metal when the shader is made; Metal's refusal comes back as a `GpuException` with Metal's own text.
- `upload()` and `pixels()` read the caller's memory at the address and length given, trusted as ext-metal trusts an address. A length and an offset are multiples of four bytes, and pixels must fit the texture at the place given.
- `read()` answers memory Metal allocates in a shared buffer, owned by the `PixelMemory` it answers.
- A `CAMetalLayer` handed to `Gpu::target()` is ext-metal's object; the driver knows it by its native handle.

### docker image inspect omniesp-platformio:latest
[
{
"Id": "sha256:879c9e71160355cbaaca51cfdccd2517e020f085f9d05a7c1b05a2cf8df59815",
"RepoTags": [
"omniesp-platformio:latest"
],
"RepoDigests": [
"omniesp-platformio@sha256:879c9e71160355cbaaca51cfdccd2517e020f085f9d05a7c1b05a2cf8df59815"
],
"Comment": "buildkit.dockerfile.v0",
"Created": "2026-10-25T16:39:18.949078985Z",
"Config": {
"Env": [
"PATH=/usr/local/bin:/usr/local/sbin:/usr/local/bin:/usr/sbin:/usr/bin:/sbin:/bin",
"LANG=C.UTF-8",
"GPG_KEY=7169605F62C751356D054A26A821E680E5FA6305",
"PYTHON_VERSION=3.12.15",
"PYTHON_SHA256=c2c4321961fab0fb999d66e0cecf521c2ab3994c7992873ea99e306c1094fd5a",
"PIP_DISABLE_PIP_VERSION_CHECK=1",
"PLATFORMIO_DISABLE_PROGRESSBAR=1",
"PLATFORMIO_SETTING_ENABLE_TELEMETRY=no"
],
"Cmd": [
"python3"
],
"WorkingDir": "/workspace"
},
"Architecture": "amd64",
"Os": "linux",
"Size": 7725405150,
"RootFS": {
"Type": "layers",
"Layers": [
"sha256:a70f6272827f64e1427d048ced77491aab5d64ab95725e56920802ff391197d7",
"sha256:33d3a946838548b1885b1068b960a88e41537b6996342c8fc2c767a6879e62f4",
"sha256:500ecb68a701ad0437ae759f35178f2ddbc48e10a0bc6dc345548054f737df6a",
"sha256:93881a54803b57e0039f40fd78de98b41b69b55d025c431544788fd84f0904cd",
"sha256:0146e73e98534009f45619c6a9f493136e008270dac4231ae1a5a621e860c1d4",
"sha256:167038509b35c7c1ddc464e287c41b88a880fa4c703d5f55566149318a8f874f"
]
},
"Metadata": {
"LastTagTime": "2026-10-25T17:12:56.601725233Z"
},
"Descriptor": {
"mediaType": "application/vnd.oci.image.index.v1+json",
"digest": "sha256:879c9e71160355cbaaca51cfdccd2517e020f085f9d05a7c1b05a2cf8df59815",
"size": 856
},
"Identity": {
"Build": [
{
"Ref": "oytlg2mxcs0ei9285mjzsxj16",
"CreatedAt": "2026-10-25T17:32:10.357118389Z"
}
]
}
}
]


---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------

### docker run --rm omniesp-platformio:latest pio --version
PlatformIO Core, version 6.2.0


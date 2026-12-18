#ifndef AVIS_WS2_EXPORTS
#define AVIS_WS2_EXPORTS
#endif
#define WIN32_LEAN_AND_MEAN
#include <winsock2.h>
#include <ws2tcpip.h>
#include "avis_ws2.h"

static int g_wsaReady = 0;

AVIS_WS2_API int AVIS_CALL AvisWs2_Init(void) {
    if (g_wsaReady) return 1;
    WSADATA wsa;
    if (WSAStartup(MAKEWORD(2, 2), &wsa) != 0) return 0;
    g_wsaReady = 1;
    return 1;
}

AVIS_WS2_API void AVIS_CALL AvisWs2_Shutdown(void) {
    if (g_wsaReady) {
        WSACleanup();
        g_wsaReady = 0;
    }
}

AVIS_WS2_API int AVIS_CALL AvisWs2_GetLastError(void) {
    return WSAGetLastError();
}

AVIS_WS2_API int AVIS_CALL AvisWs2_SetNonBlocking(uint64_t sock, int nonBlocking) {
    if (!sock || (SOCKET)sock == INVALID_SOCKET) return 0;
    u_long mode = nonBlocking ? 1UL : 0UL;
    return (ioctlsocket((SOCKET)sock, FIONBIO, &mode) == 0) ? 1 : 0;
}

AVIS_WS2_API int AVIS_CALL AvisWs2_SetTimeoutMs(uint64_t sock, int recvTimeoutMs, int sendTimeoutMs) {
    if (!sock || (SOCKET)sock == INVALID_SOCKET) return 0;
    SOCKET s = (SOCKET)sock;
    int ok = 1;
    if (recvTimeoutMs >= 0) {
        DWORD rcv = (DWORD)recvTimeoutMs;
        if (setsockopt(s, SOL_SOCKET, SO_RCVTIMEO, (const char*)&rcv, sizeof(rcv)) != 0) ok = 0;
    }
    if (sendTimeoutMs >= 0) {
        DWORD snd = (DWORD)sendTimeoutMs;
        if (setsockopt(s, SOL_SOCKET, SO_SNDTIMEO, (const char*)&snd, sizeof(snd)) != 0) ok = 0;
    }
    return ok;
}

AVIS_WS2_API int AVIS_CALL AvisWs2_SetNoDelay(uint64_t sock, int noDelay) {
    if (!sock || (SOCKET)sock == INVALID_SOCKET) return 0;
    int flag = noDelay ? 1 : 0;
    return (setsockopt((SOCKET)sock, IPPROTO_TCP, TCP_NODELAY, (const char*)&flag, sizeof(flag)) == 0) ? 1 : 0;
}

AVIS_WS2_API int AVIS_CALL AvisWs2_ResolveHost(const char* host, char* outIpBuf, int maxIpBytes) {
    if (!outIpBuf || maxIpBytes <= 0) return 0;
    outIpBuf[0] = '\0';
    if (!host || !host[0]) return 0;
    if (!g_wsaReady && !AvisWs2_Init()) return 0;

    struct addrinfo hints;
    ZeroMemory(&hints, sizeof(hints));
    hints.ai_family   = AF_INET;
    hints.ai_socktype = SOCK_STREAM;

    struct addrinfo* res = NULL;
    if (getaddrinfo(host, NULL, &hints, &res) != 0 || !res) return 0;

    struct sockaddr_in* sa = (struct sockaddr_in*)res->ai_addr;
    const char* ipStr = inet_ntop(AF_INET, &sa->sin_addr, outIpBuf, (socklen_t)maxIpBytes);
    freeaddrinfo(res);
    return (ipStr != NULL) ? lstrlenA(outIpBuf) : 0;
}

AVIS_WS2_API uint64_t AVIS_CALL AvisWs2_TcpConnect(const char* host, uint16_t port, int timeoutMs) {
    if (!host || !host[0] || port == 0) return 0;
    if (!g_wsaReady && !AvisWs2_Init()) return 0;

    char portStr[16];
    wsprintfA(portStr, "%u", (unsigned int)port);

    struct addrinfo hints;
    ZeroMemory(&hints, sizeof(hints));
    hints.ai_family   = AF_INET;
    hints.ai_socktype = SOCK_STREAM;
    hints.ai_protocol = IPPROTO_TCP;

    struct addrinfo* res = NULL;
    if (getaddrinfo(host, portStr, &hints, &res) != 0 || !res) return 0;

    SOCKET s = socket(res->ai_family, res->ai_socktype, res->ai_protocol);
    if (s == INVALID_SOCKET) {
        freeaddrinfo(res);
        return 0;
    }

    if (timeoutMs > 0) {
        AvisWs2_SetNonBlocking((uint64_t)s, 1);
        int rc = connect(s, res->ai_addr, (int)res->ai_addrlen);
        if (rc == SOCKET_ERROR) {
            int err = WSAGetLastError();
            if (err != WSAEWOULDBLOCK && err != WSAEINPROGRESS) {
                closesocket(s);
                freeaddrinfo(res);
                return 0;
            }
            WSAPOLLFD pfd;
            pfd.fd      = s;
            pfd.events  = POLLWRNORM;
            pfd.revents = 0;
            if (WSAPoll(&pfd, 1, timeoutMs) <= 0 || (pfd.revents & (POLLERR | POLLHUP | POLLNVAL))) {
                closesocket(s);
                freeaddrinfo(res);
                return 0;
            }
        }
        AvisWs2_SetNonBlocking((uint64_t)s, 0);
    } else {
        if (connect(s, res->ai_addr, (int)res->ai_addrlen) == SOCKET_ERROR) {
            closesocket(s);
            freeaddrinfo(res);
            return 0;
        }
    }

    freeaddrinfo(res);
    return (uint64_t)s;
}

AVIS_WS2_API uint64_t AVIS_CALL AvisWs2_TcpListen(const char* bindIp, uint16_t port, int backlog) {
    if (port == 0) return 0;
    if (!g_wsaReady && !AvisWs2_Init()) return 0;

    SOCKET s = socket(AF_INET, SOCK_STREAM, IPPROTO_TCP);
    if (s == INVALID_SOCKET) return 0;

    int reuse = 1;
    setsockopt(s, SOL_SOCKET, SO_REUSEADDR, (const char*)&reuse, sizeof(reuse));

    struct sockaddr_in addr;
    ZeroMemory(&addr, sizeof(addr));
    addr.sin_family = AF_INET;
    addr.sin_port   = htons(port);
    if (!bindIp || !bindIp[0] || lstrcmpA(bindIp, "0.0.0.0") == 0) {
        addr.sin_addr.s_addr = htonl(INADDR_ANY);
    } else if (inet_pton(AF_INET, bindIp, &addr.sin_addr) != 1) {
        closesocket(s);
        return 0;
    }

    if (bind(s, (struct sockaddr*)&addr, sizeof(addr)) == SOCKET_ERROR) {
        closesocket(s);
        return 0;
    }
    if (listen(s, (backlog > 0) ? backlog : SOMAXCONN) == SOCKET_ERROR) {
        closesocket(s);
        return 0;
    }
    return (uint64_t)s;
}

AVIS_WS2_API uint64_t AVIS_CALL AvisWs2_TcpAccept(uint64_t listenSock, char* outClientIp, int maxIpBytes, uint16_t* outClientPort) {
    if (outClientIp && maxIpBytes > 0) outClientIp[0] = '\0';
    if (outClientPort) *outClientPort = 0;
    if (!listenSock || (SOCKET)listenSock == INVALID_SOCKET) return 0;

    struct sockaddr_in clientAddr;
    int addrLen = sizeof(clientAddr);
    SOCKET client = accept((SOCKET)listenSock, (struct sockaddr*)&clientAddr, &addrLen);
    if (client == INVALID_SOCKET) return 0;

    if (outClientIp && maxIpBytes > 0) {
        inet_ntop(AF_INET, &clientAddr.sin_addr, outClientIp, (socklen_t)maxIpBytes);
    }
    if (outClientPort) {
        *outClientPort = ntohs(clientAddr.sin_port);
    }
    return (uint64_t)client;
}

AVIS_WS2_API uint64_t AVIS_CALL AvisWs2_UdpOpen(const char* bindIp, uint16_t port) {
    if (!g_wsaReady && !AvisWs2_Init()) return 0;

    SOCKET s = socket(AF_INET, SOCK_DGRAM, IPPROTO_UDP);
    if (s == INVALID_SOCKET) return 0;

    int bcast = 1;
    setsockopt(s, SOL_SOCKET, SO_BROADCAST, (const char*)&bcast, sizeof(bcast));

    if (port > 0 || (bindIp && bindIp[0])) {
        struct sockaddr_in addr;
        ZeroMemory(&addr, sizeof(addr));
        addr.sin_family = AF_INET;
        addr.sin_port   = htons(port);
        if (!bindIp || !bindIp[0] || lstrcmpA(bindIp, "0.0.0.0") == 0) {
            addr.sin_addr.s_addr = htonl(INADDR_ANY);
        } else if (inet_pton(AF_INET, bindIp, &addr.sin_addr) != 1) {
            closesocket(s);
            return 0;
        }
        if (bind(s, (struct sockaddr*)&addr, sizeof(addr)) == SOCKET_ERROR) {
            closesocket(s);
            return 0;
        }
    }
    return (uint64_t)s;
}

AVIS_WS2_API int AVIS_CALL AvisWs2_CloseSocket(uint64_t sock) {
    if (!sock || (SOCKET)sock == INVALID_SOCKET) return 0;
    shutdown((SOCKET)sock, SD_BOTH);
    return (closesocket((SOCKET)sock) == 0) ? 1 : 0;
}

AVIS_WS2_API int AVIS_CALL AvisWs2_GetPeerIp(uint64_t sock, char* outIpBuf, int maxIpBytes, uint16_t* outPort) {
    if (outIpBuf && maxIpBytes > 0) outIpBuf[0] = '\0';
    if (outPort) *outPort = 0;
    if (!sock || (SOCKET)sock == INVALID_SOCKET) return 0;

    struct sockaddr_in addr;
    int len = sizeof(addr);
    if (getpeername((SOCKET)sock, (struct sockaddr*)&addr, &len) != 0) return 0;

    if (outIpBuf && maxIpBytes > 0) {
        inet_ntop(AF_INET, &addr.sin_addr, outIpBuf, (socklen_t)maxIpBytes);
    }
    if (outPort) *outPort = ntohs(addr.sin_port);
    return 1;
}

BOOL WINAPI DllMain(HINSTANCE hinstDLL, DWORD fdwReason, LPVOID lpvReserved) {
    (void)lpvReserved;
    if (fdwReason == DLL_PROCESS_ATTACH) {
        DisableThreadLibraryCalls(hinstDLL);
    } else if (fdwReason == DLL_PROCESS_DETACH && !lpvReserved) {
        AvisWs2_Shutdown();
    }
    return TRUE;
}

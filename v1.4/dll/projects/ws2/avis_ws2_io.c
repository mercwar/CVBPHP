#ifndef AVIS_WS2_EXPORTS
#define AVIS_WS2_EXPORTS
#endif
#define WIN32_LEAN_AND_MEAN
#include <winsock2.h>
#include <ws2tcpip.h>
#include "avis_ws2.h"

AVIS_WS2_API int AVIS_CALL AvisWs2_SendBytes(uint64_t sock, const void* data, int byteCount) {
    if (!sock || (SOCKET)sock == INVALID_SOCKET || !data || byteCount < 0) return -1;
    if (byteCount == 0) return 0;

    SOCKET s = (SOCKET)sock;
    const char* p = (const char*)data;
    int sentTotal = 0;

    while (sentTotal < byteCount) {
        int n = send(s, p + sentTotal, byteCount - sentTotal, 0);
        if (n <= 0) {
            int err = WSAGetLastError();
            if (err == WSAEWOULDBLOCK && sentTotal > 0) return sentTotal;
            return -1;
        }
        sentTotal += n;
    }
    return sentTotal;
}

AVIS_WS2_API int AVIS_CALL AvisWs2_SendStr(uint64_t sock, const char* utf8Text) {
    if (!utf8Text) return 0;
    return AvisWs2_SendBytes(sock, utf8Text, lstrlenA(utf8Text));
}

AVIS_WS2_API int AVIS_CALL AvisWs2_RecvBytes(uint64_t sock, void* outBuf, int maxBytes) {
    if (!sock || (SOCKET)sock == INVALID_SOCKET || !outBuf || maxBytes <= 0) return -1;
    int n = recv((SOCKET)sock, (char*)outBuf, maxBytes, 0);
    if (n == 0) return 0; // Graceful peer close
    if (n < 0) {
        int err = WSAGetLastError();
        if (err == WSAEWOULDBLOCK || err == WSAETIMEDOUT) return -2; // No data yet / timeout
        return -1; // Socket error
    }
    return n;
}

AVIS_WS2_API int AVIS_CALL AvisWs2_RecvLine(uint64_t sock, char* outLineBuf, int maxBytes) {
    if (!outLineBuf || maxBytes <= 1) return -1;
    outLineBuf[0] = '\0';
    if (!sock || (SOCKET)sock == INVALID_SOCKET) return -1;

    SOCKET s = (SOCKET)sock;
    int w = 0;
    while (w < maxBytes - 1) {
        char ch = 0;
        int n = recv(s, &ch, 1, 0);
        if (n == 0) {
            outLineBuf[w] = '\0';
            return (w > 0) ? w : 0;
        }
        if (n < 0) {
            outLineBuf[w] = '\0';
            int err = WSAGetLastError();
            if (err == WSAEWOULDBLOCK || err == WSAETIMEDOUT) return (w > 0) ? w : -2;
            return -1;
        }
        if (ch == '\n') break;
        if (ch != '\r') outLineBuf[w++] = ch;
    }
    outLineBuf[w] = '\0';
    return w;
}

AVIS_WS2_API int AVIS_CALL AvisWs2_UdpSendTo(uint64_t sock, const char* host, uint16_t port, const void* data, int byteCount) {
    if (!sock || (SOCKET)sock == INVALID_SOCKET || !host || !host[0] || port == 0 || !data || byteCount < 0) return -1;

    char ipBuf[64] = {0};
    struct sockaddr_in dst;
    ZeroMemory(&dst, sizeof(dst));
    dst.sin_family = AF_INET;
    dst.sin_port   = htons(port);

    if (inet_pton(AF_INET, host, &dst.sin_addr) != 1) {
        if (AvisWs2_ResolveHost(host, ipBuf, sizeof(ipBuf)) <= 0) return -1;
        if (inet_pton(AF_INET, ipBuf, &dst.sin_addr) != 1) return -1;
    }

    int n = sendto((SOCKET)sock, (const char*)data, byteCount, 0, (struct sockaddr*)&dst, sizeof(dst));
    return (n >= 0) ? n : -1;
}

AVIS_WS2_API int AVIS_CALL AvisWs2_UdpRecvFrom(uint64_t sock, void* outBuf, int maxBytes, char* outSenderIp, int maxIpBytes, uint16_t* outSenderPort) {
    if (outSenderIp && maxIpBytes > 0) outSenderIp[0] = '\0';
    if (outSenderPort) *outSenderPort = 0;
    if (!sock || (SOCKET)sock == INVALID_SOCKET || !outBuf || maxBytes <= 0) return -1;

    struct sockaddr_in src;
    int srcLen = sizeof(src);
    int n = recvfrom((SOCKET)sock, (char*)outBuf, maxBytes, 0, (struct sockaddr*)&src, &srcLen);
    if (n < 0) {
        int err = WSAGetLastError();
        if (err == WSAEWOULDBLOCK || err == WSAETIMEDOUT) return -2;
        return -1;
    }
    if (outSenderIp && maxIpBytes > 0) {
        inet_ntop(AF_INET, &src.sin_addr, outSenderIp, (socklen_t)maxIpBytes);
    }
    if (outSenderPort) *outSenderPort = ntohs(src.sin_port);
    return n;
}

AVIS_WS2_API int AVIS_CALL AvisWs2_PollRead(uint64_t sock, int timeoutMs) {
    if (!sock || (SOCKET)sock == INVALID_SOCKET) return -1;
    WSAPOLLFD pfd;
    pfd.fd      = (SOCKET)sock;
    pfd.events  = POLLRDNORM;
    pfd.revents = 0;
    int rc = WSAPoll(&pfd, 1, timeoutMs);
    if (rc < 0) return -1;
    if (rc == 0) return 0;
    if (pfd.revents & (POLLERR | POLLNVAL)) return -1;
    return (pfd.revents & (POLLRDNORM | POLLHUP)) ? 1 : 0;
}

AVIS_WS2_API int AVIS_CALL AvisWs2_PollWrite(uint64_t sock, int timeoutMs) {
    if (!sock || (SOCKET)sock == INVALID_SOCKET) return -1;
    WSAPOLLFD pfd;
    pfd.fd      = (SOCKET)sock;
    pfd.events  = POLLWRNORM;
    pfd.revents = 0;
    int rc = WSAPoll(&pfd, 1, timeoutMs);
    if (rc < 0) return -1;
    if (rc == 0) return 0;
    if (pfd.revents & (POLLERR | POLLHUP | POLLNVAL)) return -1;
    return (pfd.revents & POLLWRNORM) ? 1 : 0;
}

#ifndef AVIS_WS2_H
#define AVIS_WS2_H

#include <stdint.h>
#include <stddef.h>

#if defined(AVIS_WS2_EXPORTS)
  #define AVIS_WS2_API __declspec(dllexport)
#else
  #define AVIS_WS2_API __declspec(dllimport)
#endif

#define AVIS_CALL __stdcall

#ifdef __cplusplus
extern "C" {
#endif

// 1. Winsock2 Lifecycle, Socket Creation & Controls (avis_ws2_core.c)
AVIS_WS2_API int      AVIS_CALL AvisWs2_Init(void);
AVIS_WS2_API void     AVIS_CALL AvisWs2_Shutdown(void);
AVIS_WS2_API int      AVIS_CALL AvisWs2_GetLastError(void);

AVIS_WS2_API uint64_t AVIS_CALL AvisWs2_TcpConnect(const char* host, uint16_t port, int timeoutMs);
AVIS_WS2_API uint64_t AVIS_CALL AvisWs2_TcpListen(const char* bindIp, uint16_t port, int backlog);
AVIS_WS2_API uint64_t AVIS_CALL AvisWs2_TcpAccept(uint64_t listenSock, char* outClientIp, int maxIpBytes, uint16_t* outClientPort);
AVIS_WS2_API uint64_t AVIS_CALL AvisWs2_UdpOpen(const char* bindIp, uint16_t port);
AVIS_WS2_API int      AVIS_CALL AvisWs2_CloseSocket(uint64_t sock);

AVIS_WS2_API int      AVIS_CALL AvisWs2_SetNonBlocking(uint64_t sock, int nonBlocking);
AVIS_WS2_API int      AVIS_CALL AvisWs2_SetTimeoutMs(uint64_t sock, int recvTimeoutMs, int sendTimeoutMs);
AVIS_WS2_API int      AVIS_CALL AvisWs2_SetNoDelay(uint64_t sock, int noDelay);
AVIS_WS2_API int      AVIS_CALL AvisWs2_ResolveHost(const char* host, char* outIpBuf, int maxIpBytes);
AVIS_WS2_API int      AVIS_CALL AvisWs2_GetPeerIp(uint64_t sock, char* outIpBuf, int maxIpBytes, uint16_t* outPort);

// 2. TCP / UDP I/O & Polling (avis_ws2_io.c)
AVIS_WS2_API int      AVIS_CALL AvisWs2_SendBytes(uint64_t sock, const void* data, int byteCount);
AVIS_WS2_API int      AVIS_CALL AvisWs2_SendStr(uint64_t sock, const char* utf8Text);
AVIS_WS2_API int      AVIS_CALL AvisWs2_RecvBytes(uint64_t sock, void* outBuf, int maxBytes);
AVIS_WS2_API int      AVIS_CALL AvisWs2_RecvLine(uint64_t sock, char* outLineBuf, int maxBytes);

AVIS_WS2_API int      AVIS_CALL AvisWs2_UdpSendTo(uint64_t sock, const char* host, uint16_t port, const void* data, int byteCount);
AVIS_WS2_API int      AVIS_CALL AvisWs2_UdpRecvFrom(uint64_t sock, void* outBuf, int maxBytes, char* outSenderIp, int maxIpBytes, uint16_t* outSenderPort);

AVIS_WS2_API int      AVIS_CALL AvisWs2_PollRead(uint64_t sock, int timeoutMs);
AVIS_WS2_API int      AVIS_CALL AvisWs2_PollWrite(uint64_t sock, int timeoutMs);

#ifdef __cplusplus
}
#endif

#endif /* AVIS_WS2_H */

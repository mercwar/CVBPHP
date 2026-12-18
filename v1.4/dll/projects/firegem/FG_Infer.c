#define FIREGEM_EXPORTS
#pragma warning(disable: 4996)

#include "FG_Infer.h"
#include "FG_Model.h"
#include "FG_Events.h"
#include "llama.h"
#include <stdarg.h>
#include <stdio.h>
#include <stdlib.h>
#include <string.h>

static char g_infer_last_err[512] = {0};

static void FG_Infer_SetError(const char* fmt, ...) {
    va_list args;
    va_start(args, fmt);
    vsnprintf(g_infer_last_err, sizeof(g_infer_last_err), fmt, args);
    va_end(args);
}

static void FG_ClearContextMemory(struct llama_context* ctx) {
    llama_memory_t mem = llama_get_memory(ctx);
    if (mem) {
        llama_memory_clear(mem, true);
    }
}

int32_t FG_Infer_Generate(
    void*       model_handle,
    const char* user_prompt,
    char*       out_reply,
    int32_t     out_max_bytes,
    int32_t     max_tokens,
    float       temperature
) {
    struct llama_model* model = NULL;
    struct llama_context* ctx = NULL;
    const struct llama_vocab* vocab = NULL;
    const char* sys_prompt = NULL;
    char* full_prompt = NULL;
    size_t full_cap = 0;
    int32_t n_ctx = 0;
    int32_t n_prompt_tokens = 0;
    llama_token* prompt_tokens = NULL;
    struct llama_batch batch;
    struct llama_sampler_chain_params sparams;
    struct llama_sampler* smpl = NULL;
    int32_t out_pos = 0;
    int32_t generated = 0;
    int32_t n_past = 0;
    llama_token first_tok = -1;

    (void)temperature;
    g_infer_last_err[0] = '\0';

    if (!out_reply || out_max_bytes <= 1) {
        FG_Infer_SetError("FG_Infer_Generate: invalid output buffer");
        return -1;
    }
    out_reply[0] = '\0';

    if (!model_handle || !firegem_model_is_loaded(model_handle)) {
        FG_Infer_SetError("FG_Infer_Generate: model is not loaded");
        snprintf(out_reply, (size_t)out_max_bytes, "%s", g_infer_last_err);
        return -1;
    }

    model = (struct llama_model*)firegem_get_llama_model(model_handle);
    ctx   = (struct llama_context*)firegem_get_llama_context(model_handle);
    if (!model || !ctx) {
        FG_Infer_SetError("FG_Infer_Generate: invalid llama model or context pointer");
        snprintf(out_reply, (size_t)out_max_bytes, "%s", g_infer_last_err);
        return -1;
    }

    if (!user_prompt || user_prompt[0] == '\0') {
        FG_Infer_SetError("FG_Infer_Generate: user prompt is empty");
        snprintf(out_reply, (size_t)out_max_bytes, "%s", g_infer_last_err);
        return -1;
    }

    if (max_tokens <= 0) {
        max_tokens = 256;
    }

    vocab = llama_model_get_vocab(model);
    if (!vocab) {
        FG_Infer_SetError("FG_Infer_Generate: failed to acquire model vocab");
        snprintf(out_reply, (size_t)out_max_bytes, "%s", g_infer_last_err);
        return -1;
    }

    sys_prompt = firegem_prompt_active_text();
    if (!sys_prompt || sys_prompt[0] == '\0') {
        sys_prompt = "Respond in the fewest possible sentences. Output only requested code or direct answers with zero filler.";
    }

    full_cap = strlen(sys_prompt) + strlen(user_prompt) + 256;
    full_prompt = (char*)malloc(full_cap);
    if (!full_prompt) {
        FG_Infer_SetError("FG_Infer_Generate: out of memory formatting prompt");
        snprintf(out_reply, (size_t)out_max_bytes, "%s", g_infer_last_err);
        return -1;
    }

    snprintf(
        full_prompt,
        full_cap,
        "<|im_start|>system\n%s<|im_end|>\n<|im_start|>user\n%s<|im_end|>\n<|im_start|>assistant\n",
        sys_prompt,
        user_prompt
    );

    n_ctx = (int32_t)llama_n_ctx(ctx);
    prompt_tokens = (llama_token*)malloc((size_t)n_ctx * sizeof(llama_token));
    if (!prompt_tokens) {
        free(full_prompt);
        FG_Infer_SetError("FG_Infer_Generate: out of memory allocating token buffer");
        snprintf(out_reply, (size_t)out_max_bytes, "%s", g_infer_last_err);
        return -1;
    }

    n_prompt_tokens = llama_tokenize(
        vocab,
        full_prompt,
        (int32_t)strlen(full_prompt),
        prompt_tokens,
        n_ctx - 8,
        true,
        true
    );
    free(full_prompt);

    if (n_prompt_tokens <= 0) {
        free(prompt_tokens);
        FG_Infer_SetError("FG_Infer_Generate: tokenization failed (rc=%d, n_ctx=%d)", n_prompt_tokens, n_ctx);
        snprintf(out_reply, (size_t)out_max_bytes, "%s", g_infer_last_err);
        return -1;
    }

    FG_ClearContextMemory(ctx);

    batch = llama_batch_init(n_ctx, 0, 1);
    batch.n_tokens = n_prompt_tokens;
    for (int32_t i = 0; i < n_prompt_tokens; i++) {
        batch.token[i]     = prompt_tokens[i];
        batch.pos[i]       = i;
        batch.n_seq_id[i]  = 1;
        batch.seq_id[i][0] = 0;
        batch.logits[i]    = (i == n_prompt_tokens - 1) ? 1 : 0;
    }
    free(prompt_tokens);

    if (llama_decode(ctx, batch) != 0) {
        llama_batch_free(batch);
        FG_Infer_SetError("FG_Infer_Generate: llama_decode failed on prompt");
        snprintf(out_reply, (size_t)out_max_bytes, "%s", g_infer_last_err);
        return -1;
    }

    n_past = n_prompt_tokens;

    sparams = llama_sampler_chain_default_params();
    smpl = llama_sampler_chain_init(sparams);
    llama_sampler_chain_add(smpl, llama_sampler_init_greedy());

    while (generated < max_tokens && n_past < (n_ctx - 4)) {
        llama_token new_token = llama_sampler_sample(smpl, ctx, -1);
        if (generated == 0) {
            first_tok = new_token;
        }
        llama_sampler_accept(smpl, new_token);

        if (llama_vocab_is_eog(vocab, new_token)) {
            break;
        }

        char piece[256];
        int32_t n_chars = llama_token_to_piece(vocab, new_token, piece, sizeof(piece) - 1, 0, false);
        if (n_chars > 0) {
            piece[n_chars] = '\0';
            if (strstr(piece, "<|im_end|>") != NULL || strstr(piece, "<|endoftext|>") != NULL) {
                break;
            }
            if (out_pos + n_chars < out_max_bytes - 1) {
                memcpy(out_reply + out_pos, piece, (size_t)n_chars);
                out_pos += n_chars;
                out_reply[out_pos] = '\0';
            } else {
                break;
            }
        }

        batch.n_tokens     = 1;
        batch.token[0]     = new_token;
        batch.pos[0]       = n_past;
        batch.n_seq_id[0]  = 1;
        batch.seq_id[0][0] = 0;
        batch.logits[0]    = 1;
        n_past++;

        if (llama_decode(ctx, batch) != 0) {
            break;
        }
        generated++;
    }

    llama_batch_free(batch);
    llama_sampler_free(smpl);

    if (out_pos == 0) {
        out_pos = snprintf(
            out_reply,
            (size_t)out_max_bytes,
            "[Diag] prompt_tokens=%d, generated=%d, first_tok=%d, eog=%d",
            n_prompt_tokens,
            generated,
            (int)first_tok,
            (int)llama_vocab_eos(vocab)
        );
    }

    firegem_event_trigger("avis.firegem.reply", (uint64_t)out_pos);
    return out_pos;
}

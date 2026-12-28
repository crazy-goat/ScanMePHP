// Bad input and failed allocations at the entry points of the encoder. Links the
// object files directly, because encode_for_debug() is hidden in the shared lib.
#include "encoder.hpp"
#include "scanme_qr.h"
#include <cstdio>
#include <cstdlib>
#include <new>
#include <stdexcept>

// Replaced to make the n-th allocation fail and to count the blocks still alive.
static int live_blocks = 0;
static int fail_in = 0;

void* operator new(std::size_t size) {
    if (fail_in > 0) {
        --fail_in;
        if (fail_in == 0)
            throw std::bad_alloc();
    }
    void* p = std::malloc(size ? size : 1);
    if (p == nullptr)
        throw std::bad_alloc();
    ++live_blocks;
    return p;
}

void* operator new[](std::size_t size) { return operator new(size); }

void operator delete(void* p) noexcept {
    if (p != nullptr)
        --live_blocks;
    std::free(p);
}

void operator delete[](void* p) noexcept { operator delete(p); }
void operator delete(void* p, std::size_t) noexcept { operator delete(p); }
void operator delete[](void* p, std::size_t) noexcept { operator delete(p); }

static int failures = 0;

static void check(bool ok, const char* what) {
    printf("  %s: %s\n", ok ? "OK" : "FAIL", what);
    if (!ok)
        ++failures;
}

static bool debug_entry_rejects(const char* data, size_t len) {
    int penalties[8];
    try {
        scanme::encode_for_debug(data, len, scanme::ECL::M, penalties);
    } catch (const std::invalid_argument&) {
        return true;
    }
    return false;
}

int main() {
    check(debug_entry_rejects("", 0), "encode_for_debug rejects empty data");
    check(debug_entry_rejects(nullptr, 5), "encode_for_debug rejects NULL data");

    scanme_qr_result_t out{};
    check(scanme_qr_encode(nullptr, 5, 1, &out) == -1, "scanme_qr_encode rejects NULL data");
    check(scanme_qr_encode("HELLO", 5, 1, nullptr) == -1, "scanme_qr_encode rejects NULL out");
    check(scanme_qr_encode_matrix(nullptr, 5, 1) == nullptr,
          "scanme_qr_encode_matrix rejects NULL data");
    scanme_qr_result_free(nullptr);
    scanme_qr_matrix_free(nullptr);

    // Fail the first allocation, then the second, and so on until the call succeeds.
    int failed_calls = 0;
    bool leaked = false;
    scanme_qr_matrix_t* matrix = nullptr;
    for (int n = 1; n <= 16 && matrix == nullptr; ++n) {
        const int before = live_blocks;
        fail_in = n;
        matrix = scanme_qr_encode_matrix("HELLO", 5, 1);
        fail_in = 0;
        if (matrix == nullptr) {
            ++failed_calls;
            leaked = leaked || live_blocks != before;
        }
    }
    check(matrix != nullptr && failed_calls >= 2, "both allocations were made to fail");
    check(!leaked, "a failed allocation leaves no block behind");
    scanme_qr_matrix_free(matrix);

    printf("%s (%d failures)\n", failures == 0 ? "ALL PASSED" : "FAILURES", failures);
    return failures > 0 ? 1 : 0;
}

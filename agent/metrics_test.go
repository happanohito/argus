package main

import (
	"context"
	"encoding/json"
	"net/http"
	"net/http/httptest"
	"strings"
	"testing"
)

func TestUsageSince(t *testing.T) {
	previous, err := parseCPU(strings.NewReader("cpu 100 0 0 400 0 0 0 0 15 0\n"))
	if err != nil {
		t.Fatal(err)
	}
	current, err := parseCPU(strings.NewReader("cpu 125 0 0 470 5 0 0 0 20 0\n"))
	if err != nil {
		t.Fatal(err)
	}
	value, err := usageSince(previous, current)
	if err != nil || value != 25 {
		t.Fatalf("usageSince = (%v, %v), want (25, nil)", value, err)
	}
}

func TestParseMemory(t *testing.T) {
	value, err := parseMemory(strings.NewReader("MemTotal: 1000 kB\nMemFree: 100 kB\nMemAvailable: 400 kB\n"))
	if err != nil || value != 60 {
		t.Fatalf("parseMemory = (%v, %v), want (60, nil)", value, err)
	}
}

func TestSendMetrics(t *testing.T) {
	want := metrics{CPUPercent: 0, MemoryPercent: 75}
	server := httptest.NewTLSServer(http.HandlerFunc(func(response http.ResponseWriter, request *http.Request) {
		var sample metrics
		if err := json.NewDecoder(request.Body).Decode(&sample); err != nil || sample != want {
			t.Errorf("sample = (%+v, %v), want (%+v, nil)", sample, err, want)
		}
		if request.Method != http.MethodPost || request.Header.Get("Authorization") != "Bearer test-token" {
			t.Error("unexpected method or Authorization header")
		}
		response.WriteHeader(http.StatusNoContent)
	}))
	defer server.Close()

	if err := send(context.Background(), server.Client(), server.URL, "test-token", want); err != nil {
		t.Fatal(err)
	}
}

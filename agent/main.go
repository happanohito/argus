package main

import (
	"bytes"
	"context"
	"encoding/hex"
	"encoding/json"
	"flag"
	"fmt"
	"log"
	"math/rand/v2"
	"net/http"
	"net/url"
	"os"
	"os/signal"
	"strings"
	"syscall"
	"time"
)

const interval = 30 * time.Second

type metrics struct {
	CPUPercent    float64 `json:"cpu_percent"`
	MemoryPercent float64 `json:"memory_percent"`
}

func main() {
	endpoint := flag.String("endpoint", "", "HTTPS URL of the argus metrics endpoint")
	tokenFile := flag.String("token-file", "", "path to the VM's monitoring token file")
	flag.Parse()

	ctx, cancel := signal.NotifyContext(context.Background(), os.Interrupt, syscall.SIGTERM)
	defer cancel()
	if err := run(ctx, *endpoint, *tokenFile); err != nil {
		log.Fatal(err)
	}
}

func run(ctx context.Context, endpoint, tokenFile string) error {
	target, err := url.Parse(endpoint)
	if err != nil || target.Scheme != "https" || target.Hostname() == "" || target.User != nil || target.RawQuery != "" || target.Fragment != "" {
		return fmt.Errorf("endpoint must be an HTTPS URL without credentials, a query, or a fragment")
	}

	contents, err := os.ReadFile(tokenFile)
	if err != nil {
		return fmt.Errorf("read token file: %w", err)
	}
	token := strings.ToLower(strings.TrimSpace(string(contents)))
	if decoded, err := hex.DecodeString(token); err != nil || len(decoded) != 32 {
		return fmt.Errorf("token file must contain a 64-character hexadecimal token")
	}

	client := &http.Client{
		Timeout: 10 * time.Second,
		CheckRedirect: func(*http.Request, []*http.Request) error {
			return http.ErrUseLastResponse
		},
	}
	previous, err := readCPU()
	if err != nil {
		return err
	}

	timer := time.NewTimer(time.Second + rand.N(interval-time.Second))
	defer timer.Stop()

	for {
		select {
		case <-ctx.Done():
			return nil
		case <-timer.C:
			// Schedule the next cycle before collecting or sending this sample.
			timer.Reset(interval)
		}

		current, err := readCPU()
		if err != nil {
			log.Print(err)
			continue
		}
		cpu, err := usageSince(previous, current)
		previous = current
		if err != nil {
			log.Print(err)
			continue
		}
		memory, err := readMemory()
		if err != nil {
			log.Print(err)
			continue
		}
		if err := send(ctx, client, target.String(), token, metrics{CPUPercent: cpu, MemoryPercent: memory}); err != nil && ctx.Err() == nil {
			log.Print(err)
		}
	}
}

func send(ctx context.Context, client *http.Client, endpoint, token string, sample metrics) error {
	body, err := json.Marshal(sample)
	if err != nil {
		return fmt.Errorf("encode metrics: %w", err)
	}
	request, err := http.NewRequestWithContext(ctx, http.MethodPost, endpoint, bytes.NewReader(body))
	if err != nil {
		return err
	}
	request.Header.Set("Authorization", "Bearer "+token)
	request.Header.Set("Content-Type", "application/json")
	request.Header.Set("Accept", "application/json")

	response, err := client.Do(request)
	if err != nil {
		return fmt.Errorf("send metrics: %w", err)
	}
	defer response.Body.Close()
	if response.StatusCode != http.StatusNoContent {
		return fmt.Errorf("send metrics: argus returned HTTP %d", response.StatusCode)
	}
	return nil
}

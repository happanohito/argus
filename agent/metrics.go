package main

import (
	"bufio"
	"fmt"
	"io"
	"os"
	"strconv"
	"strings"
)

type cpuTicks struct {
	total uint64
	idle  uint64
}

func readCPU() (cpuTicks, error) {
	file, err := os.Open("/proc/stat")
	if err != nil {
		return cpuTicks{}, err
	}
	defer file.Close()
	return parseCPU(file)
}

func parseCPU(reader io.Reader) (cpuTicks, error) {
	scanner := bufio.NewScanner(reader)
	if !scanner.Scan() {
		return cpuTicks{}, fmt.Errorf("cannot read CPU totals from /proc/stat")
	}
	fields := strings.Fields(scanner.Text())
	if len(fields) < 9 || fields[0] != "cpu" {
		return cpuTicks{}, fmt.Errorf("invalid CPU totals in /proc/stat")
	}

	// Linux includes guest time in user and nice, so count only the first eight fields.
	var ticks cpuTicks
	for index, field := range fields[1:9] {
		value, err := strconv.ParseUint(field, 10, 64)
		if err != nil {
			return cpuTicks{}, fmt.Errorf("invalid CPU counter in /proc/stat: %w", err)
		}
		ticks.total += value
		if index == 3 || index == 4 {
			ticks.idle += value
		}
	}
	return ticks, nil
}

func usageSince(previous, current cpuTicks) (float64, error) {
	if current.total <= previous.total || current.idle < previous.idle {
		return 0, fmt.Errorf("CPU counters did not advance consistently")
	}
	total := current.total - previous.total
	idle := current.idle - previous.idle
	if idle > total {
		return 0, fmt.Errorf("idle CPU time exceeded total CPU time")
	}
	return 100 * float64(total-idle) / float64(total), nil
}

func readMemory() (float64, error) {
	file, err := os.Open("/proc/meminfo")
	if err != nil {
		return 0, err
	}
	defer file.Close()
	return parseMemory(file)
}

func parseMemory(reader io.Reader) (float64, error) {
	scanner := bufio.NewScanner(reader)
	values := make(map[string]uint64, 2)
	for scanner.Scan() {
		fields := strings.Fields(scanner.Text())
		if len(fields) < 2 || (fields[0] != "MemTotal:" && fields[0] != "MemAvailable:") {
			continue
		}
		value, err := strconv.ParseUint(fields[1], 10, 64)
		if err != nil {
			return 0, fmt.Errorf("invalid memory counter in /proc/meminfo: %w", err)
		}
		values[fields[0]] = value
	}
	if err := scanner.Err(); err != nil {
		return 0, err
	}
	total := values["MemTotal:"]
	available, found := values["MemAvailable:"]
	if total == 0 || !found || available > total {
		return 0, fmt.Errorf("invalid memory totals in /proc/meminfo")
	}
	return 100 * float64(total-available) / float64(total), nil
}
